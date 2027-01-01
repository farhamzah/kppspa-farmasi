<?php

namespace App\Console\Commands;

use App\Models\PkpaEnrollment;
use App\Models\PkpaEnrollmentRequirement;
use App\Models\PkpaInternalSupervisorEligibility;
use App\Models\PkpaPlacementPlan;
use App\Models\PkpaPracticeDomain;
use App\Models\PkpaProgramSite;
use App\Models\PkpaSiteAvailabilityPeriod;
use App\Models\PkpaSiteFieldSupervisor;
use App\Models\User;
use App\Services\PkpaPlacementPlanService;
use App\Services\PkpaRotationAssignmentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ImportPkpaPlacementCsvCommand extends Command
{
    protected $signature = 'pkpa:import-placement-csv
        {file : Path relatif terhadap storage/app, misalnya imports/PKPA_PBF.csv}
        {--source-plan= : ID rancangan sumber yang akan dikloning}
        {--by-name : Cocokkan nama unik dan gunakan NIM kepesertaan SAFA, abaikan NIM CSV}
        {--actor= : Email admin/koordinator yang menjalankan impor}
        {--allow-unmapped-preceptor : Simpan preseptor yang belum cocok sebagai catatan, tanpa membuat akun}
        {--append-only : Tolak perubahan penempatan yang sudah ada; impor ulang yang sama dilewati}
        {--apply : Buat rancangan revisi dan simpan seluruh plotting setelah preview valid}';

    protected $description = 'Preview atau import plotting PKPA dari CSV ke rancangan revisi baru.';

    private const REQUIRED_HEADERS = [
        'nim', 'nama_mahasiswa', 'nama_wahana', 'jenis_wahana', 'tanggal_mulai', 'tanggal_selesai', 'pembimbing_dalam', 'preseptor', 'catatan',
    ];

    public function handle(PkpaPlacementPlanService $planService, PkpaRotationAssignmentService $assignmentService): int
    {
        $sourcePlanId = (int) $this->option('source-plan');
        $sourcePlan = PkpaPlacementPlan::with('program')->find($sourcePlanId);
        if (! $sourcePlan) {
            $this->error('Rancangan sumber tidak ditemukan. Gunakan --source-plan=ID.');

            return self::FAILURE;
        }

        $path = $this->argument('file');
        if (! Storage::disk('local')->exists($path)) {
            $this->error("Berkas tidak ditemukan pada storage/app/{$path}.");

            return self::FAILURE;
        }

        $rows = $this->readRows(Storage::disk('local')->path($path));
        if (isset($rows['error'])) {
            $this->error($rows['error']);

            return self::FAILURE;
        }

        $resolved = [];
        $errors = [];
        $seen = [];
        foreach ($rows as $line => $row) {
            try {
                $item = $this->resolveRow($sourcePlan, $row, $line);
                if (isset($seen[$item['requirement']->id])) {
                    throw ValidationException::withMessages(['duplicate' => 'Mahasiswa dan wahana muncul berulang (baris '.$seen[$item['requirement']->id].').']);
                }
                $seen[$item['requirement']->id] = $line;
                if ($this->option('append-only')) {
                    $existing = $sourcePlan->assignments()->where('pkpa_enrollment_requirement_id', $item['requirement']->id)->with('supervisors')->first();
                    if ($existing && ! $this->sameAssignment($existing, $item['payload'])) {
                        throw ValidationException::withMessages(['existing' => 'Penempatan wahana mahasiswa sudah ada dan berbeda. Gunakan alur revisi resmi; impor tidak menimpanya.']);
                    }
                    $item['already_exists'] = (bool) $existing;
                }
                $resolved[] = $item;
            } catch (ValidationException $exception) {
                $errors[] = 'Baris '.$line.': '.collect($exception->errors())->flatten()->join(' ');
            }
        }

        if ($errors !== []) {
            $this->error('Import dibatalkan. Tidak ada perubahan yang dibuat.');
            foreach ($errors as $error) {
                $this->line('- '.$error);
            }

            return self::FAILURE;
        }

        if ($resolved === []) {
            $this->error('Tidak ada baris penempatan pada CSV.');
            return self::FAILURE;
        }
        if ($this->option('append-only') && collect($resolved)->every(fn ($item) => $item['already_exists'])) {
            $this->info('Semua penempatan sudah cocok. Tidak ada rancangan baru atau perubahan data.');
            return self::SUCCESS;
        }

        $this->table(['NIM Core', 'Mahasiswa Core', 'Wahana', 'Pembimbing Dalam', 'Preseptor'], collect($resolved)->map(fn (array $item) => [
            $item['enrollment']->student_number, $item['enrollment']->student_name_snapshot, $item['row']['nama_wahana'], $item['internal']->name_snapshot, $item['field']?->name_snapshot ?? 'Belum ditetapkan',
        ])->all());
        $this->info(count($resolved).' baris siap diimpor ke revisi dari '.$sourcePlan->code.'.');

        foreach ($resolved as $item) {
            if ((string) $item['enrollment']->student_number !== $item['row']['nim']) {
                $this->warn($item['enrollment']->student_name_snapshot.': NIM sumber '.$item['row']['nim'].' diabaikan; memakai NIM SAFA '.$item['enrollment']->student_number.'.');
            }
            if (filled($item['row']['preseptor']) && ! $item['field']) {
                $this->warn($item['row']['nama_wahana'].': '.$item['row']['preseptor'].' hanya dicatat sebagai kontak; akun preseptor belum terhubung.');
            }
        }

        $actor = $this->option('actor')
            ? User::where('email', $this->option('actor'))->first()
            : User::where('core_user_id', $sourcePlan->updated_by_core_user_id ?: $sourcePlan->created_by_core_user_id)->first();
        if ($this->option('actor') && (! $actor || blank($actor->core_user_id) || $actor->status !== 'active' || ! $actor->hasAnyRole(['admin', 'koordinator_kp']))) {
            $this->error('Actor harus akun admin/koordinator aktif yang terhubung ke Core.');
            return self::FAILURE;
        }

        if (! $this->option('apply')) {
            $this->warn('Ini hanya preview. Jalankan ulang dengan --apply setelah hasilnya disetujui.');

            return self::SUCCESS;
        }

        try {
            $plan = DB::transaction(function () use ($sourcePlan, $planService, $assignmentService, $resolved, $actor) {
                $plan = $planService->clone($sourcePlan, [
                    'name' => $sourcePlan->name.' (Import CSV)',
                    'description' => 'Revisi otomatis dari '.$sourcePlan->code.' melalui import CSV.',
                    'copy_assignments' => true,
                ], $actor);
                $planService->setCurrent($plan, $actor);

                foreach ($resolved as $item) {
                    if ($item['already_exists'] ?? false) continue;
                    $assignmentService->save($plan, $item['requirement'], $item['payload'], $actor);
                }

                return $plan->fresh();
            });
        } catch (\Throwable $exception) {
            report($exception);
            $this->error('Import dibatalkan dan seluruh perubahan di-rollback: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Import selesai. Rancangan baru {$plan->code} (ID {$plan->id}) berstatus draft dan menjadi rancangan aktif.");
        $this->info(config('my_pkpa.preceptor_document_validation_enabled')
            ? 'Jadwal boleh diterbitkan tanpa preseptor; pengiriman logbook menunggu penetapan preseptor.'
            : 'Akun preseptor tidak diwajibkan. Logbook divalidasi Pembimbing Dalam; nilai preseptor dapat dicatat Koordinator.');

        return self::SUCCESS;
    }

    private function readRows(string $path): array
    {
        $handle = fopen($path, 'r');
        $headers = fgetcsv($handle);
        if (! is_array($headers)) {
            return ['error' => 'CSV kosong atau tidak dapat dibaca.'];
        }
        $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);
        if ($headers !== self::REQUIRED_HEADERS) {
            return ['error' => 'Header CSV tidak sesuai. Gunakan template plotting PKPA yang telah disepakati.'];
        }

        $rows = [];
        $line = 1;
        while (($values = fgetcsv($handle)) !== false) {
            $line++;
            if ($values === [null] || $values === []) {
                continue;
            }
            if (count($values) !== count($headers)) {
                return ['error' => "Jumlah kolom tidak sesuai pada baris {$line}."];
            }
            $rows[$line] = array_combine($headers, array_map(fn ($value) => trim((string) $value), $values));
        }
        fclose($handle);

        return $rows;
    }

    private function resolveRow(PkpaPlacementPlan $plan, array $row, int $line): array
    {
        foreach (['nim', 'nama_mahasiswa', 'nama_wahana', 'jenis_wahana', 'tanggal_mulai', 'tanggal_selesai', 'pembimbing_dalam'] as $key) {
            if (blank($row[$key] ?? null)) {
                throw ValidationException::withMessages([$key => "Kolom {$key} wajib diisi."]);
            }
        }

        $domain = PkpaPracticeDomain::where('code', strtoupper($row['jenis_wahana']))->where('is_active', true)->first();
        $enrollments = PkpaEnrollment::where('pkpa_program_id', $plan->pkpa_program_id)
            ->whereIn('status', ['active', 'on_hold'])
            ->get();
        $nimMatches = $enrollments->where('student_number', $row['nim']);
        if (! $this->option('by-name') && $nimMatches->count() > 1) {
            throw ValidationException::withMessages(['nim' => 'NIM tidak unik pada kepesertaan SAFA.']);
        }
        $enrollment = $this->option('by-name') ? null : $nimMatches->first();
        if (! $enrollment) {
            $nameMatches = $enrollments->filter(fn (PkpaEnrollment $candidate) => $this->studentKey($candidate->student_name_snapshot) === $this->studentKey($row['nama_mahasiswa']));
            $enrollment = $nameMatches->count() === 1 ? $nameMatches->first() : null;
        }
        if ($this->option('by-name') && (! $enrollment || blank($enrollment->student_number))) {
            throw ValidationException::withMessages(['student' => 'Nama '.$row['nama_mahasiswa'].' tidak cocok secara unik dengan peserta SAFA bernomor NIM.']);
        }
        $requirement = $enrollment?->requirements()->where('practice_domain_id', $domain?->id)->first();
        $programSites = PkpaProgramSite::with('practiceSite')->where('pkpa_program_id', $plan->pkpa_program_id)
            ->where('practice_domain_id', $domain?->id)->where('is_active', true)->whereIn('status', ['ready', 'active'])->get()
            ->filter(fn (PkpaProgramSite $site) => $this->siteMatches(
                $this->key($domain?->code === 'IND' ? \App\Support\PkpaIndustrySiteNames::canonical($site->practiceSite?->name ?? '') : $site->practiceSite?->name),
                $this->key($domain?->code === 'IND' ? \App\Support\PkpaIndustrySiteNames::canonical($row['nama_wahana']) : $row['nama_wahana'])
            ));
        $internals = PkpaInternalSupervisorEligibility::where('pkpa_program_id', $plan->pkpa_program_id)
            ->where('practice_domain_id', $domain?->id)->where('status', 'active')->get()
            ->filter(fn (PkpaInternalSupervisorEligibility $supervisor) => $this->matches($this->personKey($supervisor->name_snapshot), $this->personKey($row['pembimbing_dalam'])));
        $internal = $internals->count() === 1 ? $internals->first() : null;

        $mappingErrors = [];
        if (! $domain) $mappingErrors[] = 'Jenis wahana '.$row['jenis_wahana'].' belum aktif.';
        if (! $enrollment) $mappingErrors[] = 'Mahasiswa '.$row['nama_mahasiswa'].' tidak cocok secara unik.';
        if (! $requirement) $mappingErrors[] = 'Persyaratan wahana '.$row['jenis_wahana'].' mahasiswa belum tersedia.';
        if ($programSites->count() !== 1) $mappingErrors[] = 'Tempat program '.$row['nama_wahana'].' belum aktif atau tidak unik.';
        if (! $internal || blank($internal->core_user_id)) $mappingErrors[] = 'Pembimbing '.$row['pembimbing_dalam'].' belum eligible secara unik untuk wahana '.$row['jenis_wahana'].'.';
        if ($mappingErrors) throw ValidationException::withMessages(['mapping' => implode(' ', $mappingErrors)]);
        $site = $programSites->first();
        $availability = $site->availabilityPeriods()->whereIn('status', ['available', 'full'])
            ->whereDate('start_date', '<=', $row['tanggal_mulai'])->whereDate('end_date', '>=', $row['tanggal_selesai'])->first();
        if (! $availability) {
            throw ValidationException::withMessages(['availability' => 'Availability wahana tidak mencakup tanggal pada CSV.']);
        }

        $field = null;
        if (filled($row['preseptor'] ?? null)) {
            $fields = PkpaSiteFieldSupervisor::where('practice_site_id', $site->practice_site_id)->where('status', 'active')->get()
                ->filter(fn (PkpaSiteFieldSupervisor $supervisor) => $this->matches($this->personKey($supervisor->name_snapshot), $this->personKey($row['preseptor'])));
            $field = $fields->count() === 1 && filled($fields->first()->core_user_id) ? $fields->first() : null;
            if (! $field && (! $this->option('allow-unmapped-preceptor') || $fields->count() > 1)) {
                throw ValidationException::withMessages(['preseptor' => 'Preseptor pada CSV tidak cocok dengan data master tempat.']);
            }
        }

        $notes = filled($row['catatan'] ?? null) ? $row['catatan'] : 'Diimpor dari CSV plotting PKPA.';
        if (filled($row['preseptor']) && ! $field) $notes .= ' Preseptor/CP sumber: '.$row['preseptor'].'. Akun preseptor belum terhubung.';

        return [
            'row' => $row,
            'enrollment' => $enrollment,
            'requirement' => $requirement,
            'internal' => $internal,
            'field' => $field,
            'payload' => [
                'pkpa_program_site_id' => $site->id,
                'pkpa_site_availability_period_id' => $availability->id,
                'start_date' => $row['tanggal_mulai'],
                'end_date' => $row['tanggal_selesai'],
                'internal_supervisor_eligibility_id' => $internal->id,
                'site_field_supervisor_id' => $field?->id,
                'notes' => $notes,
                'planning_source' => 'csv_import',
            ],
        ];
    }

    private function key(?string $value): string
    {
        return preg_replace('/[^a-z0-9]+/', '', strtolower((string) $value));
    }

    private function sameAssignment($assignment, array $payload): bool
    {
        return ! in_array($assignment->status, ['cancelled', 'superseded'], true)
            && (int) $assignment->pkpa_program_site_id === (int) $payload['pkpa_program_site_id']
            && $assignment->start_date->toDateString() === $payload['start_date']
            && $assignment->end_date->toDateString() === $payload['end_date']
            && (string) $assignment->notes === (string) $payload['notes']
            && (int) $assignment->supervisors->where('supervisor_type', 'internal')->first()?->internal_supervisor_eligibility_id === (int) $payload['internal_supervisor_eligibility_id']
            && (int) $assignment->supervisors->where('supervisor_type', 'field')->first()?->site_field_supervisor_id === (int) ($payload['site_field_supervisor_id'] ?? 0);
    }

    private function personKey(?string $value): string
    {
        $ignored = ['apt', 'dr', 's', 'm', 'farm', 'far', 'si', 'kes', 'hum', 'mm', 'ti', 'msc', 'mmrs'];
        $tokens = preg_split('/[^a-z0-9]+/', strtolower((string) $value), -1, PREG_SPLIT_NO_EMPTY);

        return implode('', array_values(array_filter($tokens, fn (string $token) => ! in_array($token, $ignored, true))));
    }

    private function studentKey(?string $value): string
    {
        $key = $this->key($value);
        // Known spelling variants from the supplied roster; never use fuzzy identity matching.
        return match ($key) {
            'novielissanurhasanah' => 'novielisanurhasanah',
            'muhammadfirmansyah' => 'muhamadfirmansyah',
            'andinasaharaagusti' => 'andinasaharaagustin',
            'triwahyunitaspardede' => 'triwahyunityaspardede',
            default => $key,
        };
    }

    private function matches(string $left, string $right): bool
    {
        if ($left === '' || $right === '') {
            return false;
        }

        return $left === $right
            || (min(strlen($left), strlen($right)) >= 8 && (str_starts_with($left, $right) || str_starts_with($right, $left)));
    }

    private function siteMatches(string $left, string $right): bool
    {
        if ($left === '' || $right === '') {
            return false;
        }

        // Some master sites omit a city suffix used by the approved schedule.
        return $left === $right
            || (min(strlen($left), strlen($right)) >= 6 && (str_starts_with($left, $right) || str_starts_with($right, $left)));
    }
}
