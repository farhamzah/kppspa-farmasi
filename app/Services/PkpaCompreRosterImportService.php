<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\PkpaCompreExaminerLink;
use App\Models\PkpaCompreSession;
use App\Models\PkpaEnrollment;
use App\Models\PkpaProgram;
use App\Models\PkpaPublishedAssignmentSupervisor;
use App\Models\User;
use App\Support\PkpaComprePolicy;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class PkpaCompreRosterImportService
{
    private const EXPECTED_DAYS = ['2026-12-29' => 18, '2026-12-30' => 18];

    private function nameKey(string $value, array $aliases = []): string
    {
        $value = strtolower(Str::ascii(explode(',', $value, 2)[0]));
        $value = (string) preg_replace('/^(?:(?:dr|apt|prof)\.?\s+)+/', '', trim($value));
        $value = (string) preg_replace('/\s+(?:s\.?\s*farm\.?|s\.?\s*si\.?|m\.?\s*(?:farm|si|ti|kes|hum|m|t)\.?).*$/', '', $value);
        $key = (string) preg_replace('/[^a-z0-9]/', '', $value);

        return $aliases[$key] ?? $key;
    }

    private function roomKey(string $name, string $building): string
    {
        if ($name === $building) {
            return '*';
        }
        if (! str_starts_with($name, $building.' / ')) {
            return $name;
        }
        $number = substr($name, strlen($building.' / '));

        return preg_match('/^(?:(?:LT4[- ])?(?:RUANG|R)[- ]?)?([1-5])$/i', $number, $matches)
            ? 'R'.$matches[1] : strtoupper($number);
    }

    private function assessorsByName(PkpaProgram $program, PkpaCompreScheduleService $schedule, array $aliases): array
    {
        $assessors = [];
        $users = $schedule->assessors()->with('roles')->get();
        $byCore = $users->groupBy('core_user_id');
        foreach ($users as $user) {
            $assessors[$this->nameKey($user->name, $aliases)][$user->id] = $user;
        }

        // Official placement snapshots may retain a lecturer's formal name while login uses a shorter or different display name.
        $supervisors = PkpaPublishedAssignmentSupervisor::query()->where('supervisor_type', 'internal')
            ->where('status', 'assigned')->whereNotNull('name_snapshot')->whereNotNull('core_user_id')
            ->whereHas('assignment.publication', fn ($q) => $q->current()->where('pkpa_program_id', $program->id))
            ->distinct()->get(['core_user_id', 'name_snapshot']);
        foreach ($supervisors as $supervisor) {
            $key = $this->nameKey($supervisor->name_snapshot, $aliases);
            foreach ($byCore->get($supervisor->core_user_id, []) as $user) {
                $assessors[$key][$user->id] = $user;
            }
        }

        return $assessors;
    }

    public function programFor(array $document): PkpaProgram
    {
        $rows = collect($document['sessions'] ?? []);
        if ($rows->countBy('date')->sortKeys()->all() !== self::EXPECTED_DAYS
            || $rows->pluck('nim')->uniqueStrict()->count() !== 36
            || ($document['sources'] ?? []) !== ['409/D/A/2026', '410/D/A/2026']) {
            throw new RuntimeException('Daftar harus tepat 36 NIM unik dari dua undangan asli (18 per tanggal).');
        }
        $program = PkpaProgram::where('code', 'PKPA-2026-G1')->sole();
        if ($program->id !== ($document['program_id'] ?? null)) {
            throw new RuntimeException('ID program dalam daftar tidak cocok dengan PKPA-2026-G1 pada database ini.');
        }

        return $program;
    }

    private function plan(array $document, PkpaCompreScheduleService $schedule): array
    {
        $program = $this->programFor($document);
        $rows = collect($document['sessions']);
        $aliases = $document['name_aliases'] ?? [];
        if (! is_array($aliases) || collect($aliases)->contains(fn ($value, $key) => ! is_string($key) || ! is_string($value)
            || ! preg_match('/^[a-z0-9]+$/', $key) || ! preg_match('/^[a-z0-9]+$/', $value))) {
            throw new RuntimeException('Alias nama tidak valid.');
        }
        $building = DB::table('pkpa_compre_rooms')->where('code', 'GEDUNG-B')->value('name');
        if (! $building) {
            throw new RuntimeException('Ruang Sidang Gedung B belum tersedia.');
        }
        $enrollments = PkpaEnrollment::where('pkpa_program_id', $program->id)->whereIn('status', ['active', 'completed'])
            ->whereIn('student_number', $rows->pluck('nim'))->get()->groupBy('student_number');
        $assessors = $this->assessorsByName($program, $schedule, $aliases);
        $existing = PkpaCompreSession::with('externalScore.examinerLink', 'internalScores')
            ->where(fn ($q) => $q->whereBetween('starts_at', ['2026-12-29 00:00:00', '2026-12-30 23:59:59'])
                ->orWhere(fn ($q) => $q->where('stage', 'I')->whereIn('pkpa_enrollment_id', $enrollments->flatten()->pluck('id'))))
            ->get();
        $errors = [];
        $planned = [];
        foreach ($rows as $row) {
            $label = $row['date'].' #'.$row['no'].' '.$row['student'];
            $fail = function (string $message) use (&$errors, $label) {
                $errors[] = $label.': '.$message;
            };
            $matches = $enrollments->get($row['nim'], collect());
            $student = $matches->count() === 1 ? $matches->first() : null;
            if (! $student || $this->nameKey($student->student_name_snapshot ?? '', $aliases) !== $this->nameKey($row['student'], $aliases)) {
                $fail('NIM/nama tidak cocok atau tidak unik di SAFA.');

                continue;
            }
            if (! preg_match('/^Ruang ([1-5])$/', $row['room'], $room)
                || ! preg_match('/^[0-2]\d:[0-5]\d$/', $row['start']) || blank($row['external'] ?? null)) {
                $fail('Ruang, waktu, atau nama penguji eksternal tidak valid.');

                continue;
            }
            $start = Carbon::createFromFormat('!Y-m-d H:i', $row['date'].' '.$row['start'], config('app.timezone'));
            $ends = $start->copy()->addMinutes(PkpaComprePolicy::DURATION);
            if ($start->format('H:i') !== $row['start'] || $ends->format('H:i') !== $row['end']) {
                $fail('Waktu berbeda dari slot 90 menit dalam undangan.');

                continue;
            }
            $panel = [];
            foreach (['chair', 'internal_1', 'internal_2'] as $slot) {
                $candidates = $assessors[$this->nameKey($row[$slot], $aliases)] ?? [];
                if (count($candidates) !== 1) {
                    $reason = $candidates === [] ? 'tidak cocok dengan akun PKPA aktif' : 'cocok dengan lebih dari satu akun PKPA aktif';
                    $fail('Akun '.$slot.' '.$reason.': '.$row[$slot]);

                    continue;
                }
                $panel[$slot] = reset($candidates);
            }
            $ids = collect($panel)->map(fn (User $user) => $user->id);
            if ($ids->unique()->count() !== 3) {
                if ($ids->count() === 3) {
                    $fail('Peran pembimbing dan dua penguji internal harus berbeda.');
                }

                continue;
            }
            if (! $panel['chair']->hasRole('pembimbing_dalam') || ! $student->currentPublishedAssignments()
                ->forSupervisor('internal', $panel['chair']->core_user_id)->exists()) {
                $fail('Ketua dari undangan belum cocok dengan pembimbing dalam aktif di SAFA: '.$row['chair']);

                continue;
            }
            $roomCode = 'LT4-RUANG-'.$room[1];
            $external = $this->nameKey($row['external']);
            $old = $existing->first(fn ($session) => $session->stage === 'I' && $session->pkpa_enrollment_id === $student->id);
            if ($old) {
                $oldPanel = $old->internalScores->pluck('assessor_user_id', 'panel_slot');
                if (! $old->starts_at->equalTo($start) || ! $old->ends_at->equalTo($ends)
                    || $this->roomKey($old->room, $building) !== $this->roomKey($building.' / '.$roomCode, $building)
                    || $old->external_domain !== PkpaComprePolicy::ALL_DOMAINS
                    || $this->nameKey($old->externalScore?->examinerLink?->examiner_name ?? '') !== $external
                    || $ids->contains(fn ($id, $slot) => (int) $oldPanel->get($slot) !== $id)) {
                    $fail('Sudah memiliki sesi dengan waktu/ruang/panel berbeda. Tidak ditimpa.');

                    continue;
                }
            } elseif (! $start->isFuture()) {
                $fail('Slot sudah dimulai atau berlalu; jadwal baru tidak dibuat.');

                continue;
            }
            $planned[] = compact('row', 'label', 'student', 'start', 'ends', 'roomCode', 'external', 'ids', 'old');
        }

        if ($errors !== []) {
            throw new RuntimeException(implode(PHP_EOL, array_unique($errors)));
        }
        $plan = collect($planned);
        foreach ($planned as $index => $item) {
            $room = $this->roomKey($building.' / '.$item['roomCode'], $building);
            foreach ($plan->slice($index + 1) as $other) {
                if ($item['start']->gte($other['ends']) || $other['start']->gte($item['ends'])) {
                    continue;
                }
                if ($item['roomCode'] === $other['roomCode'] || $item['external'] === $other['external'] || $item['ids']->intersect($other['ids'])->isNotEmpty()) {
                    $errors[] = $item['label'].' bentrok dengan '.$other['label'].'.';
                }
            }
            foreach ($existing as $old) {
                if ($old->id === $item['old']?->id || $item['start']->gte($old->ends_at) || $old->starts_at->gte($item['ends'])) {
                    continue;
                }
                if (in_array($this->roomKey($old->room, $building), ['*', $room], true)
                    || $item['external'] === $this->nameKey($old->externalScore?->examinerLink?->examiner_name ?? '')
                    || $item['ids']->intersect($old->internalScores->pluck('assessor_user_id'))->isNotEmpty()) {
                    $errors[] = $item['label'].' bentrok dengan sesi yang sudah ada #'.$old->id.'.';
                }
            }
        }
        $links = PkpaCompreExaminerLink::where('pkpa_program_id', $program->id)->where('stage', 'I')->whereNull('revoked_at')
            ->where('expires_at', '>', now())->whereIn('exam_date', array_keys(self::EXPECTED_DAYS))->with('scores')->get();
        $groups = $plan->reject(fn ($item) => $item['old'])->groupBy(fn ($item) => $item['row']['date'].'|'.$item['external']);
        $groupLinks = [];
        foreach ($groups as $groupKey => $group) {
            $first = $group->first();
            $last = $group->max('ends');
            $linkMatches = $links->filter(fn ($link) => $link->exam_date->toDateString() === $first['row']['date']
                && $this->nameKey($link->examiner_name) === $first['external']);
            if ($linkMatches->isEmpty()) {
                $groupLinks[$groupKey] = null;

                continue;
            }
            $link = $linkMatches->first();
            if ($linkMatches->count() !== 1 || $link->expires_at->lte($last)
                || $group->contains(fn ($item) => ! $link->scores->firstWhere('pkpa_enrollment_id', $item['student']->id))) {
                $errors[] = $first['row']['date'].' / '.$first['row']['external'].': penugasan tautan yang sudah ada ganda, kurang peserta, atau berakhir terlalu dini.';

                continue;
            }
            $groupLinks[$groupKey] = $link;
        }
        if ($errors !== []) {
            throw new RuntimeException(implode(PHP_EOL, array_unique($errors)));
        }

        return [$program, $plan, $groups, $groupLinks];
    }

    public function run(array $document, PkpaCompreScheduleService $schedule, User $actor, bool $apply): array
    {
        $operation = function () use ($document, $schedule, $actor, $apply) {
            if ($apply) {
                DB::table('pkpa_compre_rooms')->where('code', 'GEDUNG-B')->lockForUpdate()->first();
            }
            [$program, $plan, $groups, $groupLinks] = $this->plan($document, $schedule);
            if ($apply) {
                $externalService = app(PkpaCompreExternalService::class);
                foreach ($groups as $key => $group) {
                    $first = $group->first();
                    $link = $groupLinks[$key];
                    if (! $link) {
                        [$link] = $externalService->issue([
                            'pkpa_program_id' => $program->id,
                            'exam_date' => $first['row']['date'],
                            'exam_label' => 'Sidang Komprehensif PKPA Tahap I',
                            'examiner_name' => $first['row']['external'],
                            'institution' => 'Penguji eksternal PKPA (instansi tidak tercantum di undangan)',
                            'expires_at' => $group->max('ends')->copy()->addDays(7)->endOfDay()->toDateTimeString(),
                            'enrollment_ids' => $group->map(fn ($item) => $item['student']->id)->all(),
                        ], $actor);
                    }
                    $scores = $link->scores()->get()->keyBy('pkpa_enrollment_id');
                    foreach ($group as $item) {
                        $schedule->schedule([
                            'external_score_id' => $scores[$item['student']->id]->id,
                            'internal_one' => $item['ids']['internal_1'],
                            'internal_two' => $item['ids']['internal_2'],
                            'chair' => $item['ids']['chair'],
                            'starts_at' => $item['start']->format('Y-m-d\TH:i'),
                            'room_number' => $item['roomCode'],
                        ], $actor);
                    }
                }
            }

            return ['total' => $plan->count(), 'existing' => $plan->filter(fn ($item) => $item['old'])->count(),
                'new' => $plan->reject(fn ($item) => $item['old'])->count()];
        };

        return $apply ? DB::transaction($operation, 3) : $operation();
    }
}
