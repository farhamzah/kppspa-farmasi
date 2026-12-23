<?php

namespace App\Services;

use App\Models\PkpaPreceptorAssessmentLink;
use App\Models\PkpaProgram;
use App\Models\PkpaRotationComponentScore;
use App\Models\User;
use App\Support\PkpaPreceptorAssessment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PkpaPreceptorLinkService
{
    public const SCORE_RELATIONS = [
        'assessment.scheme', 'assessment.rotationRun.enrollment', 'assessment.rotationRun.practiceDomain',
        'assessment.rotationRun.practiceDomainOption', 'assessment.rotationRun.practiceSite.practiceDomainOption',
        'assessment.rotationRun.academicReadinessReviews', 'assessor.supervisorHistory', 'component',
    ];

    public function __construct(private PkpaApotekAssessmentService $rubrics, private PkpaAuditService $audit) {}

    public function scoreQuery(int $programId): Builder
    {
        return PkpaRotationComponentScore::query()
            ->whereHas('assessor', fn ($q) => $q->where('assessor_type', 'field_supervisor')->where('status', '!=', 'replaced'))
            ->whereHas('assessment.rotationRun', fn ($q) => $q->where('pkpa_program_id', $programId)
                ->whereNull('cancelled_at')->whereNotIn('status', ['cancelled', 'superseded']))
            ->with(self::SCORE_RELATIONS);
    }

    public function groups(int $programId): Collection
    {
        return $this->scoreQuery($programId)->whereNotIn('status', PkpaPreceptorAssessment::FINAL_STATES)
            ->orderBy('id')->get()->filter(PkpaPreceptorAssessment::readyForLink(...))->groupBy($this->scope(...))
            ->sortBy(fn ($scores) => $scores->first()->assessment->rotationRun->practiceSite?->name);
    }

    public function issue(int $programId, int $representativeId, array $scoreIds, User $actor): array
    {
        return DB::transaction(function () use ($programId, $representativeId, $scoreIds, $actor) {
            PkpaProgram::query()->lockForUpdate()->findOrFail($programId);
            $grouped = $this->groups($programId);
            $group = $grouped->first(fn ($scores) => $scores->contains('id', $representativeId));
            $sample = $group?->first();
            if (! $sample) {
                throw ValidationException::withMessages(['score' => 'Tidak ada penilaian yang siap dibagikan pada penempatan ini.']);
            }
            $selected = $group->whereIn('id', $scoreIds);
            if ($selected->isEmpty() || $selected->count() !== count($scoreIds)) {
                throw ValidationException::withMessages(['score' => 'Daftar mahasiswa tidak cocok atau ada nilai yang sudah dikirim. Periksa pilihan terbaru.']);
            }

            $scope = $this->scope($sample);
            $old = PkpaPreceptorAssessmentLink::where('active_scope', $scope)->lockForUpdate()->first();
            if ($old) {
                $this->revoke($old, $actor);
            }
            $access = Str::random(64);
            $run = $sample->assessment->rotationRun;
            $link = PkpaPreceptorAssessmentLink::create([
                'pkpa_program_id' => $programId,
                'practice_site_id' => $run->practice_site_id,
                'assessor_name' => $sample->assessor->supervisorHistory->name_snapshot ?: $sample->assessor->name_snapshot,
                'rubric_key' => PkpaPreceptorAssessment::keyFor($run),
                'recipient_key' => PkpaPreceptorAssessment::recipientKey($sample),
                'active_scope' => $scope,
                'access_digest' => hash('sha256', $access),
                'created_by' => $actor->id,
            ]);
            $link->scores()->attach($selected->pluck('id')->all());
            $this->audit->record($actor, 'pkpa_preceptor_access_issued', $link, null, ['assessment_count' => $selected->count()]);

            return [$link, $access];
        }, 3);
    }

    public function revoke(PkpaPreceptorAssessmentLink $link, User $actor): void
    {
        DB::transaction(function () use ($link, $actor) {
            $link = PkpaPreceptorAssessmentLink::query()->lockForUpdate()->findOrFail($link->id);
            if ($link->isOpen()) {
                $link->update(['revoked_at' => now(), 'active_scope' => null]);
                $this->audit->record($actor, 'pkpa_preceptor_access_revoked', $link);
            }
        }, 3);
    }

    public function save(PkpaPreceptorAssessmentLink $link, int $scoreId, array $data, bool $submit): void
    {
        DB::transaction(function () use ($link, $scoreId, $data, $submit) {
            $current = PkpaPreceptorAssessmentLink::query()->lockForUpdate()->findOrFail($link->id);
            abort_unless($current->isOpen() && hash_equals($link->access_digest, $current->access_digest), 410);
            $score = $current->scores()->lockForUpdate()->findOrFail($scoreId);
            abort_unless($current->permits($score), 404);
            if ((int) $data['score_version'] !== (int) $score->row_version) {
                throw ValidationException::withMessages(['score' => 'Nilai sudah berubah. Buka ulang formulir dan periksa nilainya.']);
            }
            $saved = $this->rubrics->save($score, $data, $current);
            if ($submit) {
                $this->rubrics->submit($saved, $current);
                $this->closeIfComplete($current);
            }
        }, 3);
    }

    public function closeForScore(PkpaRotationComponentScore $score): void
    {
        $ids = DB::table('pkpa_preceptor_link_scores')->where('score_id', $score->id)->orderBy('link_id')->pluck('link_id');
        foreach ($ids as $id) {
            DB::transaction(function () use ($id) {
                $link = PkpaPreceptorAssessmentLink::query()->lockForUpdate()->find($id);
                if ($link) {
                    $this->closeIfComplete($link);
                }
            }, 3);
        }
    }

    public function closeIfComplete(PkpaPreceptorAssessmentLink $link): void
    {
        if ($link->isOpen() && ! $link->scores()->whereNotIn('status', PkpaPreceptorAssessment::FINAL_STATES)->exists()) {
            $link->update(['closed_at' => now(), 'active_scope' => null]);
            $this->audit->record(null, 'pkpa_preceptor_access_completed', $link);
        }
    }

    private function scope(PkpaRotationComponentScore $score): string
    {
        $run = $score->assessment->rotationRun;

        return hash('sha256', implode('|', [
            $run->pkpa_program_id, $run->practice_site_id, PkpaPreceptorAssessment::keyFor($run), PkpaPreceptorAssessment::recipientKey($score),
        ]));
    }
}
