<?php

namespace App\Console\Commands;

use App\Models\PkpaPlacementPlan;
use App\Models\PkpaPlacementPublication;
use App\Models\PkpaRotationRun;
use App\Models\User;
use App\Services\PkpaPlacementPublicationService;
use App\Services\PkpaPlacementValidationService;
use App\Services\PkpaRotationRunService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PublishPkpaIndustri2027Command extends Command
{
    protected $signature = 'pkpa:publish-industri-2027 {--plan=7 : ID rancangan yang telah diperiksa} {--actor= : Email Koordinator PKPA} {--apply : Simpan publikasi dan jadwal operasional}';
    protected $description = 'Validasi dan publikasi 36 penempatan Industri tanpa mengubah data wahana lama.';

    public function handle(PkpaPlacementValidationService $validation, PkpaPlacementPublicationService $publications, PkpaRotationRunService $runs): int
    {
        $level = DB::transactionLevel();
        DB::beginTransaction();
        try {
            $actor = User::where('email', $this->option('actor'))->firstOrFail();
            if ($actor->status !== 'active' || blank($actor->core_user_id) || ! $actor->hasRole('koordinator_kp')) {
                throw new \RuntimeException('Gunakan email Koordinator PKPA aktif yang terhubung SAFA.');
            }
            $plan = PkpaPlacementPlan::with('program')->whereKey($this->option('plan'))->where('is_current', true)->lockForUpdate()->firstOrFail();
            if ($plan->program->code !== 'PKPA-2026-G1') throw new \RuntimeException('Program tidak sesuai daftar Industri 2027.');
            $source = PkpaPlacementPublication::where('pkpa_program_id', $plan->pkpa_program_id)->where('is_current', true)->where('status', 'published')->lockForUpdate()->sole();
            // Import preview verifies the approved roster without persisting changes.
            if ($this->callSilent('pkpa:import-industri-2027', ['--actor' => $actor->email]) !== self::SUCCESS) {
                $this->line('Jalankan pkpa:import-industri-2027 --actor='.$actor->email.' untuk rincian perbedaan.');
                throw new \RuntimeException('Rancangan tidak cocok dengan daftar Industri yang disetujui.');
            }
            $rows = $plan->assignments()->whereHas('practiceDomain', fn ($q) => $q->where('code', 'IND'))->with('supervisors')->get();
            if ($rows->count() !== 36 || $rows->pluck('pkpa_enrollment_id')->unique()->count() !== 36) throw new \RuntimeException('Harus tepat 36 mahasiswa Industri.');
            $ids = $rows->pluck('pkpa_enrollment_requirement_id');
            if ((int) data_get($source->summary, 'industry_source_plan_id') === $plan->id) {
                $published = $source->assignments()->whereIn('pkpa_enrollment_requirement_id', $ids)->with('supervisors')->get();
                $matches = $rows->every(function ($row) use ($published) {
                    $p = $published->firstWhere('pkpa_enrollment_requirement_id', $row->pkpa_enrollment_requirement_id);
                    return $p && $p->source_rotation_assignment_id === $row->id && $p->practice_site_id === $row->practice_site_id
                        && $p->start_date->equalTo($row->start_date) && $p->end_date->equalTo($row->end_date)
                        && $p->supervisors->where('status', 'assigned')->pluck('source_assignment_supervisor_id')->sort()->values()->all()
                            === $row->supervisors->where('status', 'active')->pluck('id')->sort()->values()->all();
                });
                if ($published->count() !== 36 || ! $matches || PkpaRotationRun::whereIn('pkpa_enrollment_requirement_id', $ids)->whereIn('current_published_assignment_id', $published->pluck('id'))->whereNotIn('status', ['cancelled', 'superseded'])->count() !== 36) {
                    throw new \RuntimeException('Publikasi/runtime Industri berubah atau belum lengkap. Perlu pemeriksaan, tidak ditimpa otomatis.');
                }
                DB::rollBack();
                $this->info('Industri sudah dipublikasikan dan 36 jadwal operasional tersedia: '.$source->code.'. Tidak ada perubahan.');
                return self::SUCCESS;
            }
            if (PkpaRotationRun::whereIn('pkpa_enrollment_requirement_id', $ids)->exists()) throw new \RuntimeException('Runtime Industri sudah ada. Publikasi dibatalkan agar data lama tidak berubah.');
            foreach ($rows as $row) {
                if ($source->assignments()->where('pkpa_enrollment_id', $row->pkpa_enrollment_id)
                    ->whereNotIn('status', ['cancelled', 'withdrawn', 'superseded'])
                    ->whereDate('start_date', '<=', $row->end_date)->whereDate('end_date', '>=', $row->start_date)->exists()) {
                    throw new \RuntimeException('Jadwal Industri bentrok dengan jadwal resmi mahasiswa. Publikasi dibatalkan tanpa mengubah jadwal lama.');
                }
            }
            // Validate full-plan conflicts, then discard mutations to old draft rows.
            DB::beginTransaction();
            foreach ($rows as $row) {
                app(\App\Services\PkpaRotationAssignmentService::class)->save($plan, $row->requirement, [
                    'pkpa_program_site_id' => $row->pkpa_program_site_id,
                    'pkpa_site_availability_period_id' => $row->pkpa_site_availability_period_id,
                    'start_date' => $row->start_date->toDateString(), 'end_date' => $row->end_date->toDateString(),
                    'internal_supervisor_eligibility_id' => $row->supervisors->where('status', 'active')->firstWhere('supervisor_type', 'internal')?->internal_supervisor_eligibility_id,
                    'site_field_supervisor_id' => $row->supervisors->where('status', 'active')->firstWhere('supervisor_type', 'field')?->site_field_supervisor_id,
                    'planning_source' => $row->planning_source, 'notes' => $row->notes,
                ], $actor);
            }
            $result = $validation->validatePlan($plan, $actor);
            $issues = $result->issues->filter(fn ($issue) => $rows->contains('id', $issue->pkpa_rotation_assignment_id));
            $blockers = $issues->where('severity', 'error');
            $snapshot = ['scope' => 'Industri 2027', 'plan_id' => $plan->id, 'warnings' => $issues->where('severity', 'warning')->pluck('message')->unique()->values()->all(), 'validated_at' => now()->toDateTimeString()];
            DB::rollBack();
            if ($blockers->isNotEmpty()) {
                $this->table(['Kode', 'Penghambat'], $blockers->map(fn ($i) => [$i->issue_code, $i->message])->all());
                throw new \RuntimeException('Validasi Industri gagal. Tidak ada data yang diubah.');
            }
            $plan->refresh();
            foreach ($rows as $row) $row->update(['validation_status' => 'warning', 'last_validated_at' => now()]);
            $revision = $publications->appendIndustry2027($source, $plan, $rows->pluck('id')->all(), $actor);
            $revision->update(['validation_snapshot' => $snapshot]);
            $revision->setRelation('assignments', $revision->assignments()->whereIn('pkpa_enrollment_requirement_id', $ids)->with('supervisors')->get());
            $stats = $runs->createFromPublication($revision, $actor, prepareDefaults: true);
            if ($stats['created'] !== 36 || $stats['existing'] !== 0) throw new \RuntimeException('Tidak semua jadwal Industri terbentuk; transaksi dibatalkan.');
            if (! $this->option('apply')) {
                DB::rollBack();
                $this->info('Preview lulus: 36 jadwal Industri siap terbit. Semua perubahan simulasi dibatalkan. Preseptor dapat menyusul.');
            } else {
                DB::commit();
                $this->info('Publikasi berhasil: '.$revision->code.'. 36 jadwal Industri tersedia untuk mahasiswa dan pembimbing.');
                $this->info('Jadwal dan aktivitas wahana lama tidak diubah.');
                $this->info(config('my_pkpa.preceptor_document_validation_enabled')
                    ? 'Validasi preseptor masih aktif pada konfigurasi server; pengiriman logbook memerlukan penetapan preseptor.'
                    : 'Logbook divalidasi Pembimbing Dalam tanpa memerlukan akun preseptor. Nilai preseptor dapat dicatat Koordinator.');
            }
            return self::SUCCESS;
        } catch (\Throwable $exception) {
            while (DB::transactionLevel() > $level) DB::rollBack();
            $this->error($exception instanceof ValidationException ? collect($exception->errors())->flatten()->implode(' ') : $exception->getMessage());
            return self::FAILURE;
        }
    }
}
