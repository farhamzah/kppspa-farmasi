<?php

namespace App\Console\Commands;

use App\Models\PkpaPlacementPlan;
use App\Models\PkpaProgram;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ImportPkpaIndustri2027Command extends Command
{
    protected $signature = 'pkpa:import-industri-2027
        {--program=PKPA-2026-G1 : Kode program yang terdaftar}
        {--actor= : Email admin/koordinator aktif}
        {--apply : Simpan penempatan sebagai rancangan revisi baru}';

    protected $description = 'Impor 36 penempatan Industri 4 Januari - 18 Februari 2027 dengan NIM SAFA.';

    public function handle(): int
    {
        if (! $this->option('actor')) {
            $this->error('Isi --actor=email admin/koordinator untuk audit impor.');
            return self::FAILURE;
        }
        try {
            return DB::transaction(function () {
                $program = PkpaProgram::where('code', $this->option('program'))->lockForUpdate()->first();
                if (! $program) {
                    $this->error('Program tidak ditemukan.');
                    return self::FAILURE;
                }
                $plans = PkpaPlacementPlan::where('pkpa_program_id', $program->id)->where('is_current', true)->lockForUpdate()->get();
                if ($plans->count() !== 1) {
                    $this->error('Harus ada tepat satu rancangan penempatan aktif untuk program ini.');
                    return self::FAILURE;
                }
                $actor = \App\Models\User::where('email', $this->option('actor'))->firstOrFail();
                if ($actor->status !== 'active' || blank($actor->core_user_id) || ! $actor->hasAnyRole(['admin', 'koordinator_kp'])) {
                    throw new \RuntimeException('Actor tidak berwenang menjalankan impor.');
                }
                if (! $this->option('apply')) $this->warn('SIMULASI: semua perubahan berikut akan dibatalkan setelah validasi.');
                $this->prepareSites($program, $actor);
                $path = 'imports/industri-2027-approved.csv';
                Storage::disk('local')->put($path, file_get_contents(database_path('data/pkpa-industri-2027.csv')));
                $result = $this->call('pkpa:import-placement-csv', [
                    'file' => $path, '--source-plan' => $plans->sole()->id,
                    '--actor' => $this->option('actor'), '--by-name' => true,
                    '--allow-unmapped-preceptor' => true, '--append-only' => true,
                    '--apply' => true,
                ]);
                if ($result !== self::SUCCESS) throw new \RuntimeException('Impor Industri dihentikan. Data penempatan tidak diubah.');
                if ($this->option('apply')) {
                    $actor = \App\Models\User::where('email', $this->option('actor'))->firstOrFail();
                    if ($actor->status !== 'active' || blank($actor->core_user_id) || ! $actor->hasAnyRole(['admin', 'koordinator_kp'])) {
                        throw new \RuntimeException('Actor tidak berwenang memperbarui nama tempat.');
                    }
                    $sites = \App\Models\PkpaPracticeSite::whereHas('programSites', fn ($q) => $q->where('pkpa_program_id', $program->id))
                        ->whereHas('practiceDomain', fn ($q) => $q->where('code', 'IND'))->lockForUpdate()->get();
                    foreach ($sites as $site) {
                        $name = \App\Support\PkpaIndustrySiteNames::canonical($site->name);
                        if ($name === $site->name) continue;
                        $before = $site->only('name');
                        $site->update(['name' => $name, 'updated_by_core_user_id' => $actor->core_user_id]);
                        app(\App\Services\PkpaAuditService::class)->record($actor, 'industry_site_name_standardized', $site, $before, ['name' => $name]);
                        $this->info('Nama tempat diperbarui: '.$before['name'].' menjadi '.$name.'.');
                    }
                }
                if (! $this->option('apply')) throw new IndustryPreviewComplete;
                $this->info('Persiapan tempat dan impor Industri berhasil disimpan sebagai rancangan.');
                return self::SUCCESS;
            });
        } catch (IndustryPreviewComplete $exception) {
            $this->info('Preview lulus. Semua perubahan simulasi dibatalkan; jalankan --apply untuk menyimpan.');
            return self::SUCCESS;
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());
            return self::FAILURE;
        }
    }

    private function prepareSites(PkpaProgram $program, \App\Models\User $actor): void
    {
        $domain = \App\Models\PkpaPracticeDomain::where('code', 'IND')->where('is_active', true)->sole();
        $programDomain = $program->domains()->where('practice_domain_id', $domain->id)->sole();
        $handle = fopen(database_path('data/pkpa-industri-2027.csv'), 'r');
        $headers = fgetcsv($handle);
        $groups = [];
        while (($values = fgetcsv($handle)) !== false) {
            $row = array_combine($headers, $values);
            $groups[$row['nama_wahana']][] = $row;
        }
        fclose($handle);
        $key = fn ($name) => preg_replace('/[^a-z0-9]+/', '', strtolower(\App\Support\PkpaIndustrySiteNames::canonical($name)));
        $audit = app(\App\Services\PkpaAuditService::class);
        $actorFields = ['created_by_core_user_id' => $actor->core_user_id, 'updated_by_core_user_id' => $actor->core_user_id];
        foreach ($groups as $name => $rows) {
            $matches = \App\Models\PkpaPracticeSite::withTrashed()->where('practice_domain_id', $domain->id)->get()
                ->filter(fn ($site) => $key($site->name) === $key($name));
            if ($matches->count() > 1) throw new \RuntimeException('Master tempat ambigu: '.$name);
            $site = $matches->first();
            if ($site && ($site->trashed() || ! $site->is_active || $site->status !== 'active')) {
                throw new \RuntimeException('Master tempat tidak aktif; tidak diaktifkan otomatis: '.$name);
            }
            if (! $site) {
                $site = \App\Models\PkpaPracticeSite::create($actorFields + [
                    'practice_domain_id' => $domain->id, 'code' => 'IND-2027-'.strtoupper($key($name)),
                    'name' => $name, 'status' => 'active', 'is_active' => true,
                    'contact_person_name' => $rows[0]['preseptor'],
                    'notes' => 'Sumber: daftar penempatan Industri 2027 dari pengelola. Tanggal kerja sama belum diberikan.',
                ]);
                $audit->record($actor, 'industry_site_created', $site, null, $site->toArray());
            }
            $links = \App\Models\PkpaProgramSite::withTrashed()->where('pkpa_program_id', $program->id)->where('practice_site_id', $site->id)->get();
            if ($links->count() > 1) throw new \RuntimeException('Tempat program ambigu: '.$name);
            $link = $links->first();
            if ($link && ($link->trashed() || ! $link->is_active || ! in_array($link->status, ['active', 'ready'], true))) {
                throw new \RuntimeException('Tempat program tidak aktif: '.$name);
            }
            if (! $link) {
                $link = \App\Models\PkpaProgramSite::create($actorFields + [
                    'pkpa_program_id' => $program->id, 'practice_site_id' => $site->id,
                    'pkpa_program_domain_id' => $programDomain->id, 'practice_domain_id' => $domain->id,
                    'status' => 'active', 'is_active' => true,
                ]);
                $audit->record($actor, 'industry_program_site_created', $link, null, $link->toArray());
            }
            $periods = $link->availabilityPeriods()->withTrashed()->whereDate('start_date', '<=', '2027-02-18')->whereDate('end_date', '>=', '2027-01-04')->get();
            if ($periods->isEmpty()) {
                $period = $link->availabilityPeriods()->create($actorFields + [
                    'start_date' => '2027-01-04', 'end_date' => '2027-02-18',
                    'minimum_students' => 1, 'maximum_students' => count($rows), 'reserved_slots' => 0,
                    'status' => 'available', 'notes' => 'Kuota berdasarkan daftar penempatan Industri 2027 dari pengelola; jam operasional belum diberikan.',
                ]);
                $audit->record($actor, 'industry_availability_created', $period, null, $period->toArray());
            } elseif ($periods->count() !== 1 || $periods->first()->trashed()) {
                throw new \RuntimeException('Periode tempat ambigu atau dihapus: '.$name);
            }
            $this->line($name.': '.count($rows).' mahasiswa, 4 Januari - 18 Februari 2027.');
        }
    }
}

class IndustryPreviewComplete extends \RuntimeException {}
