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
                $path = 'imports/industri-2027-approved.csv';
                Storage::disk('local')->put($path, file_get_contents(database_path('data/pkpa-industri-2027.csv')));
                $result = $this->call('pkpa:import-placement-csv', [
                    'file' => $path, '--source-plan' => $plans->sole()->id,
                    '--actor' => $this->option('actor'), '--by-name' => true,
                    '--allow-unmapped-preceptor' => true, '--append-only' => true,
                    '--apply' => (bool) $this->option('apply'),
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
                return self::SUCCESS;
            });
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());
            return self::FAILURE;
        }
    }
}
