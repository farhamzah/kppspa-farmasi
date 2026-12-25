<?php

namespace App\Services;

use App\Models\PkpaCompreExaminerLink;
use App\Models\PkpaCompreExternalScore;
use App\Models\PkpaCompreScoreEvent;
use App\Models\PkpaEnrollment;
use App\Models\User;
use App\Support\PkpaCompreRubric;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PkpaCompreExternalService
{
    public function issue(array $data, User $actor): array
    {
        return DB::transaction(function () use ($data, $actor) {
            $students = PkpaEnrollment::where('pkpa_program_id', $data['pkpa_program_id'])
                ->whereIn('id', $data['enrollment_ids'])->whereIn('status', ['active', 'completed'])->lockForUpdate()->get();
            if ($students->count() !== count(array_unique($data['enrollment_ids']))) {
                throw ValidationException::withMessages(['enrollment_ids' => 'Peserta harus aktif/selesai dan berasal dari program yang dipilih.']);
            }
            $linkToken = Str::random(64);
            $link = PkpaCompreExaminerLink::create(collect($data)->only([
                'pkpa_program_id', 'stage', 'exam_label', 'exam_date', 'examiner_name', 'institution', 'contact', 'expires_at',
            ])->all() + ['token_hash' => hash('sha256', $linkToken), 'share_token' => $linkToken, 'created_by' => $actor->id]);
            foreach ($students as $student) {
                $link->scores()->create([
                    'pkpa_enrollment_id' => $student->id,
                    'student_name_snapshot' => $student->student_name_snapshot,
                    'student_number_snapshot' => $student->student_number,
                    'rubric_snapshot' => PkpaCompreRubric::definition(),
                ]);
            }
            $this->event($link, null, 'issued', $actor, null, null, ['student_ids' => $students->modelKeys(), 'expires_at' => $link->expires_at->toIso8601String()]);

            return [$link, $linkToken];
        });
    }

    public function resolve(string $token): PkpaCompreExaminerLink
    {
        $link = PkpaCompreExaminerLink::where('token_hash', hash('sha256', $token))->first();
        abort_unless($link && $link->isAvailable(), 410, 'Tautan penilaian tidak tersedia. Hubungi koordinator.');

        return $link;
    }

    public function save(PkpaCompreExaminerLink $link, int $scoreId, array $data, string $expectedHash): PkpaCompreExternalScore
    {
        return DB::transaction(function () use ($link, $scoreId, $data, $expectedHash) {
            // Lock the capability before the score so revocation and rotation also serialize with saves.
            $link = PkpaCompreExaminerLink::whereKey($link->id)->lockForUpdate()->firstOrFail();
            abort_unless($link->isAvailable() && hash_equals($link->token_hash, $expectedHash), 410, 'Tautan penilaian tidak tersedia. Hubungi koordinator.');
            $score = $link->scores()->whereHas('linkedSession', fn ($q) => $q->verified())->whereKey($scoreId)->lockForUpdate()->firstOrFail();

            return $this->saveScore($score, $link, $data);
        });
    }

    public function saveInternal(PkpaCompreExternalScore $score, array $data, User $actor): PkpaCompreExternalScore
    {
        return DB::transaction(function () use ($score, $data, $actor) {
            $score = PkpaCompreExternalScore::whereKey($score->id)->whereNotNull('compre_session_id')
                ->whereHas('compreSession', fn ($q) => $q->verified())
                ->where('assessor_user_id', $actor->id)->lockForUpdate()->firstOrFail();

            return $this->saveScore($score, null, $data, $actor);
        });
    }

    private function saveScore(PkpaCompreExternalScore $score, ?PkpaCompreExaminerLink $link, array $data, ?User $actor = null): PkpaCompreExternalScore
    {
        if ($score->status === 'submitted') {
            throw ValidationException::withMessages(['score' => 'Nilai final dikunci. Hubungi koordinator untuk koreksi.']);
        }
        $final = ($data['action'] ?? '') === 'submit';
        $data['scores'] ??= [];
        $rules = [
            'version' => ['required', 'integer', 'min:1'],
            'action' => ['required', Rule::in(['draft', 'submit'])],
            'scores' => [$final ? 'required' : 'present', 'array:'.implode(',', array_column($score->rubric_snapshot['criteria'], 'code'))],
            'strengths' => ['nullable', 'string', 'max:5000'],
            'improvements' => ['nullable', 'string', 'max:5000'],
            'decision' => [$final ? 'required' : 'nullable', Rule::in(array_keys(PkpaCompreRubric::DECISIONS))],
            'confirm' => $final ? ['accepted'] : ['nullable'],
        ];
        foreach ($score->rubric_snapshot['criteria'] as $criterion) {
            $rules['scores.'.$criterion['code']] = [$final ? 'required' : 'nullable', 'integer', 'between:1,5'];
        }
        $data = Validator::make($data, $rules)->validate();
        if ((int) $data['version'] !== $score->version) {
            throw ValidationException::withMessages(['score' => 'Penilaian telah berubah. Muat ulang halaman sebelum menyimpan.']);
        }
        $before = $this->snapshot($score);
        $scores = array_filter($data['scores'], fn ($value) => $value !== null && $value !== '');
        $total = count($scores) === count($score->rubric_snapshot['criteria'])
            ? round(collect($score->rubric_snapshot['criteria'])->sum(fn ($c) => (int) $scores[$c['code']] / 5 * $c['weight']), 2) : null;
        $score->update([
            'scores' => array_map('intval', $scores), 'total' => $total,
            'strengths' => $data['strengths'] ?? null, 'improvements' => $data['improvements'] ?? null,
            'decision' => $data['decision'] ?? null, 'status' => $final ? 'submitted' : ($score->status === 'correction' ? 'correction' : 'draft'),
            'submitted_at' => $final ? now() : null, 'version' => $score->version + 1,
        ]);
        $this->event($link, $score, $final ? 'submitted' : 'draft_saved', $actor, null, $before, $this->snapshot($score));

        return $score;
    }

    public function reopen(PkpaCompreExternalScore $score, string $reason, User $actor): void
    {
        DB::transaction(function () use ($score, $reason, $actor) {
            $link = $score->examiner_link_id === null ? null
                : PkpaCompreExaminerLink::whereKey($score->examiner_link_id)->lockForUpdate()->firstOrFail();
            $score = PkpaCompreExternalScore::whereKey($score->id)->lockForUpdate()->firstOrFail();
            if ($score->status !== 'submitted') {
                throw ValidationException::withMessages(['score' => 'Hanya nilai final yang dapat dibuka untuk koreksi.']);
            }
            $before = $this->snapshot($score);
            $score->update(['status' => 'correction', 'version' => $score->version + 1]);
            $this->event($link, $score, 'reopened', $actor, $reason, $before, $this->snapshot($score));
        });
    }

    public function changeLink(PkpaCompreExaminerLink $link, User $actor, string $reason, ?string $expiresAt = null): ?string
    {
        return DB::transaction(function () use ($link, $actor, $reason, $expiresAt) {
            $link = PkpaCompreExaminerLink::whereKey($link->id)->lockForUpdate()->firstOrFail();
            $linkToken = $expiresAt ? Str::random(64) : null;
            $link->update($linkToken ? ['token_hash' => hash('sha256', $linkToken), 'share_token' => $linkToken, 'expires_at' => $expiresAt, 'revoked_at' => null] : ['revoked_at' => now(), 'share_token' => null]);
            $this->event($link, null, $linkToken ? 'link_replaced' : 'link_revoked', $actor, $reason, null, ['expires_at' => $link->expires_at->toIso8601String()]);

            return $linkToken;
        });
    }

    private function snapshot(PkpaCompreExternalScore $score): array
    {
        return $score->only(['scores', 'strengths', 'improvements', 'decision', 'total', 'status', 'version', 'submitted_at']);
    }

    private function event(?PkpaCompreExaminerLink $link, ?PkpaCompreExternalScore $score, string $action, ?User $actor, ?string $reason, ?array $before, ?array $after): void
    {
        PkpaCompreScoreEvent::create([
            'examiner_link_id' => $link?->id, 'score_id' => $score?->id, 'action' => $action,
            'actor_user_id' => $actor?->id, 'actor_type' => ! $actor ? 'external_link_holder' : ($link || $action === 'reopened' ? 'coordinator' : 'internal_assessor'),
            'reason' => $reason, 'before' => $before, 'after' => $after,
        ]);
    }
}
