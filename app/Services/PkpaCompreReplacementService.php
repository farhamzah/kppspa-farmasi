<?php

namespace App\Services;

use App\Models\PkpaCompreExaminerLink;
use App\Models\PkpaCompreExternalScore;
use App\Models\PkpaCompreInvitationDraft;
use App\Models\PkpaCompreScoreEvent;
use App\Models\PkpaCompreSession;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PkpaCompreReplacementService
{
    public function replace(PkpaCompreSession $session, array $data, User $actor): void
    {
        DB::transaction(function () use ($session, $data, $actor) {
            // Use the same booking lock as schedule creation, then capability and score locks as in scoring.
            DB::table('pkpa_compre_rooms')->where('code', 'GEDUNG-B')->lockForUpdate()->firstOrFail();
            $external = $data['slot'] === 'external';
            $linkIds = [$session->externalScore->examiner_link_id];
            if ($external && ! empty($data['replacement_link_id'])) $linkIds[] = $data['replacement_link_id'];
            $links = PkpaCompreExaminerLink::whereKey($linkIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $session = PkpaCompreSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            $score = ($external ? $session->externalScore() : $session->internalScores()->where('panel_slot', $data['slot']))
                ->lockForUpdate()->firstOrFail();
            if ((int) $data['score_id'] !== $score->id || (int) $data['version'] !== $score->version) {
                $this->fail('Penugasan telah berubah. Muat ulang halaman sebelum mengganti penguji.');
            }
            if ($score->hasAssessmentInput()) {
                $this->fail('Penguji sudah mengisi nilai atau catatan. Pergantian ditolak; nilai lama tidak diubah.');
            }
            $before = $score->only(['assessor_user_id', 'assessor_name_snapshot', 'examiner_link_id', 'panel_slot', 'version']);
            $oldLink = $external ? $links->get($score->examiner_link_id) : null;
            $oldName = $external ? $oldLink->examiner_name : $score->assessor_name_snapshot;
            $newLink = null;
            $conflictException = null;
            if ($external) {
                $newLink = ! empty($data['replacement_link_id']) ? $links->get($data['replacement_link_id']) : null;
                if (! empty($data['replacement_link_id']) && ! $newLink) $this->fail('Tautan pengganti tidak ditemukan.');
                if ($newLink) {
                    if ($newLink->id === $oldLink->id || $newLink->pkpa_program_id !== $oldLink->pkpa_program_id
                        || $newLink->stage !== $session->stage || $newLink->exam_date->toDateString() !== $session->starts_at->toDateString()
                        || ! $newLink->isAvailable() || $newLink->expires_at->lte($session->ends_at)) {
                        $this->fail('Pilih tautan penguji lain yang aktif, satu program, tahap, dan tanggal sidang.');
                    }
                    if ($newLink->scores()->where('pkpa_enrollment_id', $score->pkpa_enrollment_id)->exists()) {
                        $this->fail('Penguji tersebut sudah mempunyai penugasan mahasiswa ini. Periksa penugasan yang ada terlebih dahulu.');
                    }
                }
                $name = $newLink?->examiner_name ?? trim($data['examiner_name']);
                $institution = $newLink?->institution ?? trim($data['institution']);
                if (mb_strtolower(trim($oldName)) === mb_strtolower($name)) $this->fail('Pilih orang pengganti yang berbeda dari penguji lama.');
                $overlap = $this->overlap($session)->whereHas('externalScore.examinerLink', fn ($q) => $q
                    ->whereRaw('LOWER(TRIM(examiner_name)) = ?', [mb_strtolower(trim($name))])
                    ->whereRaw('LOWER(TRIM(institution)) = ?', [mb_strtolower(trim($institution))]));
                $conflictException = $this->checkConflict($overlap, $session, $data, $actor);
                if (! $newLink) {
                    $expires = Carbon::parse($data['expires_at'], config('app.timezone'));
                    if ($expires->lte(now()) || $expires->lte($session->ends_at)) $this->fail('Batas tautan harus melewati waktu sekarang dan akhir sidang.');
                    $token = Str::random(64);
                    $newLink = PkpaCompreExaminerLink::create([
                        'pkpa_program_id' => $oldLink->pkpa_program_id, 'stage' => $session->stage,
                        'exam_label' => $oldLink->exam_label, 'exam_date' => $session->starts_at->toDateString(),
                        'examiner_name' => $name, 'institution' => $institution, 'expires_at' => $expires,
                        'token_hash' => hash('sha256', $token), 'share_token' => $token, 'created_by' => $actor->id,
                    ]);
                }
                $score->update(['examiner_link_id' => $newLink->id, 'version' => $score->version + 1]);
                $newName = $newLink->examiner_name;
            } else {
                $replacement = app(PkpaCompreScheduleService::class)->assessors()->whereKey($data['replacement_user_id'])->lockForUpdate()->first();
                if (! $replacement || ($data['slot'] === 'chair' && ! $replacement->hasRole('pembimbing_dalam'))) {
                    $this->fail('Pilih akun penilai aktif. Ketua pengganti harus memiliki peran Pembimbing Dalam.');
                }
                if ($session->internalScores()->where('assessor_user_id', $replacement->id)->exists()) $this->fail('Orang tersebut sudah berada dalam tim sidang ini.');
                $conflictException = $this->checkConflict($this->overlap($session)->whereHas('internalScores', fn ($q) => $q->where('assessor_user_id', $replacement->id)), $session, $data, $actor);
                $newName = user_display_name($replacement, 'pembimbing_dalam');
                $score->update(['assessor_user_id' => $replacement->id, 'assessor_name_snapshot' => $newName, 'version' => $score->version + 1]);
            }
            $after = $score->only(['assessor_user_id', 'assessor_name_snapshot', 'examiner_link_id', 'panel_slot', 'version']);
            if ($conflictException) $after['conflict_exception'] = $conflictException;
            PkpaCompreScoreEvent::create([
                'score_id' => $score->id, 'examiner_link_id' => $newLink?->id,
                'actor_user_id' => $actor->id, 'actor_type' => 'coordinator', 'action' => 'assessor_replaced',
                'reason' => $data['reason'], 'before' => $before + ['name' => $oldName], 'after' => $after + ['name' => $newName],
            ]);
            app(PkpaAuditService::class)->record($actor, 'compre_assessor_replaced', $session,
                $before + ['name' => $oldName], $after + ['name' => $newName, 'reason' => $data['reason']]);
            $this->refreshLetters($session, $actor, $data['reason'], $external, $before, $after, $oldName, $newName);
        }, 3);
    }

    private function overlap(PkpaCompreSession $session)
    {
        return PkpaCompreSession::where('id', '!=', $session->id)->where('starts_at', '<', $session->ends_at)->where('ends_at', '>', $session->starts_at);
    }

    private function checkConflict($query, PkpaCompreSession $session, array $data, User $actor): ?array
    {
        $conflicts = $query->with('externalScore')->orderBy('starts_at')->get();
        if ($conflicts->isEmpty()) return null;
        $description = $conflicts->map(fn ($other) => $other->externalScore->student_name_snapshot.' / '
            .$other->starts_at->format('d/m/Y H:i').' - '.$other->ends_at->format('H:i').' WIB / '.$other->roomLabel())->implode('; ');
        if (! in_array($data['allow_conflict'] ?? false, [true, 1, '1'], true)) {
            $this->fail('Bentrok jadwal: '.$description.'. Periksa sesi tersebut. Untuk perpindahan aktual, isi pengecualian khusus penggantian.');
        }
        if (! $actor->hasAnyRole(['admin', 'koordinator_kp'])) $this->fail('Pengecualian hanya dapat disetujui admin atau koordinator.');
        if ($conflicts->count() !== 1) $this->fail('Lebih dari satu jadwal berbenturan: '.$description.'. Pengecualian perpindahan hanya berlaku untuk satu sidang asal.');
        $other = $conflicts->sole();
        $validated = \Illuminate\Support\Facades\Validator::make($data, [
            'conflict_session_id' => ['required', 'integer', \Illuminate\Validation\Rule::in([$other->id])],
            'actual_departure' => ['required', 'date_format:Y-m-d\TH:i'],
            'actual_arrival' => ['required', 'date_format:Y-m-d\TH:i'],
            'conflict_reason' => ['required', 'string', 'min:10', 'max:1000'],
        ])->validate();
        $departure = Carbon::createFromFormat('Y-m-d\TH:i', $validated['actual_departure'], config('app.timezone'))->startOfMinute();
        $arrival = Carbon::createFromFormat('Y-m-d\TH:i', $validated['actual_arrival'], config('app.timezone'))->startOfMinute();
        if ($departure->lt($other->starts_at) || $departure->gt($other->ends_at)
            || $arrival->lt($session->starts_at) || $arrival->gte($session->ends_at) || $arrival->lt($departure)) {
            $this->fail('Waktu keluar harus berada dalam jadwal sidang asal; waktu masuk harus berada dalam jadwal sesi ini dan tidak mendahului waktu keluar.');
        }

        return [
            'session_id' => $other->id, 'student' => $other->externalScore->student_name_snapshot, 'room' => $other->roomLabel(),
            'scheduled_start' => $other->starts_at->toIso8601String(), 'scheduled_end' => $other->ends_at->toIso8601String(),
            'actual_departure' => $departure->toIso8601String(), 'actual_arrival' => $arrival->toIso8601String(),
            'reason' => $validated['conflict_reason'], 'approved_by' => $actor->id, 'approved_name' => $actor->name,
            'approved_at' => now()->toIso8601String(),
        ];
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['replacement' => $message]);
    }

    private function refreshLetters(PkpaCompreSession $session, User $actor, string $reason, bool $external, array $before, array $after, string $oldName, string $newName): void
    {
        $letters = PkpaCompreInvitationDraft::where('pkpa_program_id', $session->enrollment->pkpa_program_id)
            ->orderBy('id')->lockForUpdate()->get()->filter(fn ($letter) => ($letter->schedule_snapshot['stage'] ?? 'I') === $session->stage
                && ($external ? (! $letter->isInternal() && in_array($letter->recipient_name, [$oldName, $newName], true))
                    : ($letter->isInternal() && in_array((int) $letter->schedule_snapshot['assessor_user_id'], [(int) $before['assessor_user_id'], (int) $after['assessor_user_id']], true))));
        foreach ($letters as $letter) {
            app(PkpaCompreInvitationDraftService::class)->cancel($letter, $actor, 'Pergantian penilai: '.$reason);
            $snapshot = $letter->schedule_snapshot;
            $scores = PkpaCompreExternalScore::query();
            if ($external) {
                $scores->whereHas('examinerLink', fn ($q) => $q->where('pkpa_program_id', $letter->pkpa_program_id)
                    ->where('examiner_name', $letter->recipient_name)
                    ->when(isset($snapshot['institution']), fn ($q) => $q->where('institution', $snapshot['institution'])))
                    ->whereHas('linkedSession', fn ($q) => $q->where('stage', $session->stage))->with('linkedSession');
            } else {
                $scores->where('assessor_user_id', $snapshot['assessor_user_id'])
                    ->whereHas('compreSession', fn ($q) => $q->verified()->where('stage', $session->stage)
                        ->whereHas('enrollment', fn ($q) => $q->where('pkpa_program_id', $letter->pkpa_program_id)))->with('compreSession');
            }
            $snapshot['sessions'] = $scores->get()->map(function ($score) use ($external) {
                $assigned = $external ? $score->linkedSession : $score->compreSession;
                return ['id' => $assigned->id, 'date' => $assigned->starts_at->format('Y-m-d'), 'start' => $assigned->starts_at->format('H:i'),
                    'end' => $assigned->ends_at->format('H:i'), 'room' => $assigned->roomLabel(), 'student' => $score->student_name_snapshot,
                    'role' => $score->panel_slot === 'chair' ? 'Ketua Sidang' : 'Penguji Internal'];
            })->sortBy(['date', 'start'])->values()->all();
            $letter->update(['schedule_snapshot' => $snapshot]);
        }
    }
}
