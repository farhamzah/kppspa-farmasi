<?php

namespace App\Services;

use App\Models\PkpaEnrollment;
use App\Models\PkpaPortfolioSignedDocument;
use App\Models\PkpaProgram;
use App\Models\PkpaRotationPortfolio;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class PkpaPortfolioUploadReport
{
    public const TITLE = 'Rekap Unggahan Portofolio Bertanda Tangan';

    public const WAHANA = [
        'APT' => 'Apotek',
        'PBF' => 'PBF',
        'PEM' => 'Pemerintahan',
        'RS' => 'Rumah Sakit',
        'IND' => 'Industri',
    ];

    public const GOVERNMENT_PLACEMENTS = [
        'PUSKESMAS' => 'Puskesmas',
        'DINKES' => 'Dinas Kesehatan',
        'LOKAPOM' => 'Loka BPOM',
    ];

    public static function columns(array $filters): array
    {
        if (($filters['view'] ?? null) === 'wahana' && isset(self::WAHANA[$filters['wahana'] ?? ''])) {
            $code = $filters['wahana'];

            $placement = self::GOVERNMENT_PLACEMENTS[$filters['penempatan'] ?? ''] ?? null;

            return [$code => self::WAHANA[$code].($placement ? ' ('.$placement.')' : '')];
        }

        return self::WAHANA;
    }

    public static function headings(array $columns): array
    {
        return ['Nama mahasiswa', 'NIM', ...array_values($columns)];
    }

    public static function tableRows(Collection $rows, array $columns): array
    {
        return $rows->map(fn (array $row) => [
            $row['student']->student_name_snapshot,
            $row['student']->student_number,
            ...array_map(fn (string $code) => isset($row['documents'][$code]) ? 'Terunggah' : null, array_keys($columns)),
        ])->all();
    }

    public function portfolios(PkpaProgram $program): Builder
    {
        return PkpaRotationPortfolio::query()->where('pkpa_program_id', $program->id)
            ->where('is_current', true)->whereNotIn('status', ['cancelled', 'superseded'])
            ->whereHas('rotationRun', fn ($q) => $q->where('status', '!=', 'cancelled'))
            ->with(['practiceDomain', 'rotationRun.practiceDomainOption', 'rotationRun.practiceSite.practiceDomainOption'])
            ->latest('id');
    }

    public function placementCode(PkpaRotationPortfolio $portfolio): ?string
    {
        $run = $portfolio->rotationRun;
        $domain = $portfolio->practiceDomain?->code;
        $option = $run?->practiceDomainOption?->code ?? $run?->practiceSite?->practiceDomainOption?->code;

        if ($option === 'PUSKESMAS' || in_array($domain, ['PKM', 'PUSKESMAS'], true)) {
            return 'PUSKESMAS';
        }
        if ($domain === 'PEM' && isset(self::GOVERNMENT_PLACEMENTS[$option])) {
            return $option;
        }

        return isset(self::WAHANA[$domain]) ? $domain : null;
    }

    public static function mainVenue(?string $placementCode): ?string
    {
        return isset(self::GOVERNMENT_PLACEMENTS[$placementCode]) ? 'PEM' : $placementCode;
    }

    public function rows(?PkpaProgram $program, array $filters): Collection
    {
        if (! $program) {
            return collect();
        }

        $students = PkpaEnrollment::query()->where('pkpa_program_id', $program->id)
            ->whereIn('status', ['active', 'on_hold', 'completed'])
            ->when($filters['q'] ?? null, fn (Builder $q, string $search) => $q->where(fn (Builder $q) => $q
                ->where('student_name_snapshot', 'like', '%'.$search.'%')->orWhere('student_number', 'like', '%'.$search.'%')))
            ->orderBy('student_name_snapshot')->orderBy('id')->get(['id', 'student_name_snapshot', 'student_number']);

        $uploads = $this->documentsByEnrollment($program, collect($students->modelKeys()));

        return $students->map(function (PkpaEnrollment $student) use ($uploads, $filters) {
            $documents = [];
            foreach ($uploads->get($student->id, []) as $placement => $file) {
                $wahana = self::mainVenue($placement);
                if ($wahana === 'PEM' && filled($filters['penempatan'] ?? null) && $placement !== $filters['penempatan']) {
                    continue;
                }
                $documents[$wahana][$placement] = $file;
            }

            return ['student' => $student, 'documents' => $documents];
        })->filter(function (array $row) use ($filters) {
            $target = $filters['wahana'] ?? null;
            $status = $filters['upload'] ?? null;
            if (! $target || ! $status) {
                return true;
            }

            return isset($row['documents'][$target]) === ($status === 'uploaded');
        })->values();
    }

    public function documentsByEnrollment(PkpaProgram $program, Collection $enrollmentIds): Collection
    {
        return $this->portfolios($program)->whereIntegerInRaw('pkpa_enrollment_id', $enrollmentIds)
            ->whereHas('latestSignedDocument')->with('latestSignedDocument')->get()->groupBy('pkpa_enrollment_id')
            ->map(function (Collection $portfolios) {
                $documents = [];
                foreach ($portfolios as $portfolio) {
                    $code = $this->placementCode($portfolio);
                    $document = $portfolio->latestSignedDocument;
                    if ($code && ! isset($documents[$code]) && $this->isAvailable($document)) {
                        $documents[$code] = $document;
                    }
                }

                return $documents;
            });
    }

    public function isAvailable(?PkpaPortfolioSignedDocument $document): bool
    {
        return $document && Storage::disk($document->disk)->exists($document->path);
    }
}
