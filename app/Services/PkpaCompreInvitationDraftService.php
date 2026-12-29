<?php

namespace App\Services;

use App\Models\PkpaCompreInvitationDraft;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PkpaCompreInvitationDraftService
{
    public function cancel(PkpaCompreInvitationDraft $draft, User $actor, string $reason): void
    {
        DB::transaction(function () use ($draft, $actor, $reason) {
            $letter = PkpaCompreInvitationDraft::whereKey($draft->id)->lockForUpdate()->firstOrFail();
            if (! $letter->authorized_at) return;
            $history = $letter->authorization_history ?? [];
            $history[$letter->verification_code] = [
                'letter_number' => $letter->getRawOriginal('letter_number'), 'verification_code' => $letter->verification_code,
                'issued_on' => $letter->issued_on->toDateString(), 'authorized_at' => $letter->authorized_at->toIso8601String(),
                'authorized_by' => $letter->authorized_by, 'authorization_snapshot' => $letter->authorization_snapshot,
                'schedule_snapshot' => $letter->schedule_snapshot,
                'cancelled_at' => now()->toIso8601String(), 'cancelled_by' => $actor->id, 'reason' => $reason,
            ];
            $letter->forceFill(['authorization_history' => $history, 'letter_number' => null, 'verification_code' => null,
                'issued_on' => null, 'authorized_at' => null, 'authorized_by' => null, 'authorization_snapshot' => null])->save();
        });
    }

    public function fromInternalSchedules(int $programId, User $actor): int
    {
        return DB::transaction(function () use ($programId, $actor) {
            \App\Models\PkpaProgram::whereKey($programId)->lockForUpdate()->firstOrFail();
            $scores = \App\Models\PkpaCompreExternalScore::whereNotNull('assessor_user_id')
                ->whereHas('compreSession', fn ($q) => $q->verified()
                    ->whereHas('enrollment', fn ($q) => $q->where('pkpa_program_id', $programId)))
                ->with('compreSession')->get()->sortBy('compreSession.starts_at');
            $created = 0;
            foreach ($scores->groupBy(fn ($score) => $score->assessor_user_id.':'.$score->compreSession->stage) as $key => $items) {
                $first = $items->first();
                $snapshot = [
                    'recipient_type' => 'internal', 'assessor_user_id' => $first->assessor_user_id,
                    'sources' => ['Jadwal Sidang Komprehensif SAFA'], 'stage' => $first->compreSession->stage,
                    'location' => 'Sesuai ruang pada rincian jadwal',
                    'sessions' => $items->map(fn ($score) => [
                        'id' => $score->compreSession->id, 'date' => $score->compreSession->starts_at->format('Y-m-d'),
                        'start' => $score->compreSession->starts_at->format('H:i'), 'end' => $score->compreSession->ends_at->format('H:i'),
                        'room' => $score->compreSession->roomLabel(), 'student' => $score->student_name_snapshot,
                        'role' => $score->panel_slot === 'chair' ? 'Ketua Sidang' : 'Penguji Internal',
                    ])->values()->all(),
                ];
                $letter = PkpaCompreInvitationDraft::firstOrCreate([
                    'pkpa_program_id' => $programId, 'roster_code' => 'SAFA-INTERNAL-'.$first->compreSession->stage,
                    'recipient_key' => $key,
                ], ['recipient_name' => $first->assessor_name_snapshot, 'created_by' => $actor->id, 'schedule_snapshot' => $snapshot]);
                $created += (int) $letter->wasRecentlyCreated;
                if (! $letter->authorized_at) {
                    $letter->update(['recipient_name' => $first->assessor_name_snapshot, 'schedule_snapshot' => $snapshot]);
                }
            }
            return $created;
        });
    }

    public function fromSchedules(int $programId, User $actor): int
    {
        return DB::transaction(function () use ($programId, $actor) {
            \App\Models\PkpaProgram::whereKey($programId)->lockForUpdate()->firstOrFail();
            $sessions = \App\Models\PkpaCompreSession::whereHas('enrollment', fn ($q) => $q->where('pkpa_program_id', $programId))
                ->whereHas('externalScore.examinerLink', fn ($q) => $q->whereNull('revoked_at'))
                ->with('externalScore.examinerLink')->orderBy('starts_at')->orderBy('id')->get();
            $groups = $sessions->groupBy(function ($session) {
                $link = $session->externalScore->examinerLink;
                return hash('sha256', json_encode([$session->stage, $link->examiner_name, $link->institution]));
            });
            $created = 0;
            foreach ($groups as $key => $items) {
                $first = $items->first();
                $link = $first->externalScore->examinerLink;
                $draft = PkpaCompreInvitationDraft::firstOrCreate([
                    'pkpa_program_id' => $programId, 'roster_code' => 'SAFA-JADWAL-'.$first->stage,
                    'recipient_key' => $key,
                ], [
                    'recipient_name' => $link->examiner_name, 'created_by' => $actor->id,
                    'schedule_snapshot' => [
                        'sources' => ['Jadwal Sidang Komprehensif SAFA'],
                        'stage' => $first->stage,
                        'institution' => $link->institution,
                        'location' => 'Sesuai ruang pada rincian jadwal',
                        'sessions' => $items->map(fn ($session) => [
                            'id' => $session->id,
                            'date' => $session->starts_at->format('Y-m-d'),
                            'start' => $session->starts_at->format('H:i'),
                            'end' => $session->ends_at->format('H:i'),
                            'room' => $session->roomLabel(),
                            'student' => $session->externalScore->student_name_snapshot,
                        ])->all(),
                    ],
                ]);
                $created += (int) $draft->wasRecentlyCreated;
            }

            return $created;
        });
    }

    private const ROSTER_CODE = 'PKPA-2026-12-29-30';

    public function fromRoster(array $document, User $actor, bool $apply, PkpaCompreRosterImportService $roster): array
    {
        $program = $roster->programFor($document);
        $items = collect($document['sessions'])->groupBy(fn ($row) => Str::slug($row['external']));

        $save = function () use ($document, $actor, $apply, $program, $items) {
            $existing = PkpaCompreInvitationDraft::where('pkpa_program_id', $program->id)
                ->where('roster_code', self::ROSTER_CODE)->when($apply, fn ($q) => $q->lockForUpdate())
                ->get()->keyBy('recipient_key');
            $drafts = [];
            foreach ($items as $key => $sessions) {
                $name = $sessions->first()['external'];
                if ($key === '' || strlen($key) > 150 || $sessions->pluck('external')->uniqueStrict()->count() !== 1) {
                    throw ValidationException::withMessages(['external' => 'Nama penguji eksternal tidak dapat dikelompokkan secara unik.']);
                }
                $snapshot = [
                    'sources' => $document['sources'],
                    'location' => 'Ruang Sidang Gedung B, Lantai 4, UBP Karawang',
                    'sessions' => $sessions->sortBy(['date', 'start', 'room'])->values()
                        ->map(fn ($row) => Arr::only($row, ['date', 'start', 'end', 'room', 'student']))->all(),
                ];
                $previous = $existing->get($key);
                if ($previous && ($previous->schedule_snapshot != $snapshot || $previous->recipient_name !== $name)) {
                    throw ValidationException::withMessages(['external' => 'Draf '.$name.' sudah tersimpan dengan isi berbeda. Draf lama tidak ditimpa.']);
                }
                if ($previous) {
                    continue;
                }
                $drafts[] = [
                    'pkpa_program_id' => $program->id,
                    'roster_code' => self::ROSTER_CODE,
                    'recipient_key' => $key,
                    'recipient_name' => $name,
                    'schedule_snapshot' => $snapshot,
                    'created_by' => $actor->id,
                ];
            }
            if ($apply) {
                foreach ($drafts as $draft) {
                    PkpaCompreInvitationDraft::create($draft);
                }
            }

            return ['existing' => $items->count() - count($drafts), 'new' => count($drafts)];
        };

        return $apply ? DB::transaction($save, 3) : $save();
    }
}
