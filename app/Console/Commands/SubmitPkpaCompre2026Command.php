<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PkpaComprePortfolioReadiness;
use App\Services\PkpaCompreScheduleService;
use Illuminate\Console\Command;

class SubmitPkpaCompre2026Command extends Command
{
    protected $signature = 'pkpa:ajukan-kompre-2026
        {--actor= : Email akun Koordinator PKPA aktif}
        {--apply : Tampilkan jadwal draf dengan tiga laporan lengkap}';

    protected $description = 'Periksa kelengkapan tiga laporan dan ajukan jadwal Komprehensif Tahap I PKPA-2026-G1.';

    public function handle(PkpaCompreScheduleService $schedule, PkpaComprePortfolioReadiness $readiness): int
    {
        $actor = User::where('email', $this->option('actor'))->where('status', 'active')
            ->whereHas('roles', fn ($q) => $q->where('name', 'koordinator_kp'))->first();
        if (! $actor) {
            $this->error('Isi --actor dengan email akun Koordinator PKPA aktif.');

            return self::FAILURE;
        }

        $sessions = $schedule->portfolioOnlySessions()->orderBy('starts_at')->orderBy('id')->get();
        $drafts = $sessions->reject(fn ($session) => isset($session->eligibility_snapshot['verified_at']));
        $progress = $readiness->forSessions($drafts);
        $ready = $drafts->filter(fn ($session) => $progress[$session->id]['ready']);
        $this->table(['Total jadwal', 'Sudah diajukan', 'Siap diajukan', 'Laporan kurang', 'Kendala jadwal (3/3)'], [[
            $sessions->count(), $sessions->count() - $drafts->count(), $ready->count(),
            $progress->filter(fn ($item) => $item['missing'])->count(),
            $progress->filter(fn ($item) => ! $item['missing'] && $item['blocker'])->count(),
        ]]);
        if ($this->option('apply')) {
            $submitted = $schedule->submitReadyPortfolios($ready, $actor);
            $this->info($submitted.' jadwal diajukan. Tidak ada undangan atau tautan yang dikirim.');
            if ($submitted !== $ready->count()) {
                $this->warn('Sebagian data berubah sejak pemeriksaan. Jalankan preview kembali.');
            }
        } else {
            $this->info('Preview saja. IA tidak menghalangi pengajuan. Gunakan --apply untuk mengajukan yang siap.');
        }

        return self::SUCCESS;
    }
}
