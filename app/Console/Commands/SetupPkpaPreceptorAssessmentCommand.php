<?php

namespace App\Console\Commands;

use App\Models\PkpaProgramDomain;
use App\Models\PkpaRotationRun;
use App\Models\User;
use App\Services\PkpaAssessmentSchemeService;
use App\Services\PkpaRotationAssessmentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SetupPkpaPreceptorAssessmentCommand extends Command
{
    protected $signature = 'pkpa:setup-preceptor-assessment {--program= : Kode program PKPA} {--apply : Terapkan setelah memeriksa preview}';

    protected $description = 'Siapkan panel penilaian per wahana tanpa menggabungkan nilai atau mengubah penilaian yang sudah ada';

    public function handle(PkpaAssessmentSchemeService $schemes, PkpaRotationAssessmentService $assessments): int
    {
        if (blank($this->option('program'))) {
            $this->error('Sebutkan --program=KODE agar perubahan terbatas pada program yang dipilih.');

            return self::FAILURE;
        }
        $domains = PkpaProgramDomain::with(['program', 'practiceDomain', 'activeAssessmentScheme'])
            ->when($this->option('program'), fn ($q, $code) => $q->whereHas('program', fn ($p) => $p->where('code', $code)))
            ->whereHas('practiceDomain', fn ($q) => $q->whereIn('code', ['APT', 'PBF', 'RS', 'IND', 'PKM', 'PUSKESMAS', 'PEM']))
            ->get();
        if ($domains->isEmpty()) {
            $this->error('Program/wahana tidak ditemukan.');

            return self::FAILURE;
        }
        $rows = $domains->map(function ($domain) {
            $count = PkpaRotationRun::missingAssessmentFor($domain)->count();

            return [$domain->program->code, $domain->practiceDomain->name, $domain->activeAssessmentScheme ? 'Pertahankan skema yang ada' : 'Buat skema nilai terpisah', $count];
        });
        $this->table(['Program', 'Wahana', 'Tindakan', 'Rotasi belum memiliki panel'], $rows->all());
        if (! $this->option('apply')) {
            $this->info('Preview saja. Tidak ada perubahan. Jalankan dengan --apply setelah data diperiksa.');

            return self::SUCCESS;
        }
        $actor = User::whereHas('roles', fn ($q) => $q->whereIn('name', ['koordinator_kp', 'admin']))->first();
        if (! $actor) {
            $this->error('Koordinator/Admin tidak ditemukan.');

            return self::FAILURE;
        }
        $created = DB::transaction(function () use ($domains, $actor, $schemes, $assessments) {
            $created = 0;
            foreach ($domains as $domain) {
                $schemes->ensureVenueScheme($domain, $actor);
                $runs = PkpaRotationRun::missingAssessmentFor($domain)->get();
                foreach ($runs as $run) {
                    $assessments->createFromRun($run, $actor);
                    $created++;
                }
            }

            return $created;
        });
        $this->info("Panel dibuat: {$created}. Penilaian yang sudah ada tidak diubah. Form terbuka sehari setelah akhir wahana.");

        return self::SUCCESS;
    }
}
