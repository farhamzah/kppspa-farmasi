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
