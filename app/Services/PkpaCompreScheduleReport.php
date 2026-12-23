<?php

namespace App\Services;

use App\Models\PkpaCompreSession;
use App\Models\PkpaProgram;
use App\Support\PkpaComprePolicy;
use Illuminate\Database\Eloquent\Builder;

class PkpaCompreScheduleReport
{
    public const TITLE = 'Laporan Jadwal Sidang Komprehensif PKPA';

    public const HEADINGS = ['No', 'Tanggal / Tahap', 'Waktu (WIB)', 'Ruang', 'Mahasiswa', 'NIM', 'Ketua / Pembimbing', 'Penguji Internal 1', 'Penguji Internal 2', 'Penguji Eksternal', 'Status Sidang'];

    public function __construct(private PkpaComprePortfolioReadiness $readiness) {}

    public function programSessions(int $programId): Builder
    {
        return PkpaCompreSession::query()
            ->when($programId, fn ($q) => $q->whereHas('enrollment', fn ($q) => $q->where('pkpa_program_id', $programId)));
    }

    public function filtered(Builder $sessions, array $filters): Builder
    {
        $search = '%'.trim($filters['q'] ?? '').'%';

        return $sessions
            ->when($filters['stage'] ?? null, fn ($q, $stage) => $q->where('stage', $stage))
            ->when(filled($filters['q'] ?? null), fn ($q) => $q->whereHas('externalScore', fn ($q) => $q
                ->where(fn ($q) => $q->where('student_name_snapshot', 'like', $search)->orWhere('student_number_snapshot', 'like', $search))))
            ->when($filters['date'] ?? null, fn ($q, $date) => $q->whereDate('starts_at', $date))
            ->when(($filters['status'] ?? '') === 'verified', fn ($q) => $q->verified())
            ->when(($filters['status'] ?? '') === 'draft', fn ($q) => $q->whereNull('eligibility_snapshot->verified_at'))
            ->orderBy('starts_at')->orderBy('room')->orderBy('id');
    }

    public function data(int $programId, array $filters): array
    {
        $sessions = $this->filtered($this->programSessions($programId), $filters)
            ->with(['enrollment.program', 'externalScore.examinerLink', 'internalScores'])->get();
        $progress = $this->readiness->forSessions($sessions);
        $verified = $sessions->filter(fn ($session) => isset($session->eligibility_snapshot['verified_at']))->count();
        $rows = $sessions->values()->map(function (PkpaCompreSession $session, int $index) use ($progress): array {
            $panel = $session->internalScores->keyBy('panel_slot');
            $internals = collect(array_keys(PkpaComprePolicy::slots($session)))
                ->reject(fn ($slot) => $slot === $session->external_domain)->values()
                ->map(fn ($slot) => $panel->get($slot)?->assessor_name_snapshot ?? '-');

            $reports = $progress->get($session->id);
            $status = match (true) {
                isset($session->eligibility_snapshot['verified_at']) => 'Jadwal Tampil',
                $reports === null => 'Draf ('.count(PkpaComprePolicy::confirmedChecks($session)).'/'.count(PkpaComprePolicy::CHECKS).' syarat)',
                $reports['ready'] => 'Siap Diajukan (3/3 laporan)',
                $session->stage === 'II' && ! $reports['missing'] => $reports['blocker'] ? 'Tertahan (2/2 laporan)' : 'Konfirmasi rubrik (2/2 laporan)',
                ! $reports['missing'] => 'Tertahan (3/3 laporan)',
                default => 'Draf ('.count($reports['uploaded']).'/'.count(PkpaComprePolicy::domains($session->stage)).' laporan)',
            };

            return [
                $index + 1,
                $session->starts_at->format('d/m/Y').' / '.$session->stage,
                $session->starts_at->format('H:i').' - '.$session->ends_at->format('H:i'),
                $session->roomLabel(),
                $session->externalScore->student_name_snapshot,
                $session->externalScore->student_number_snapshot ?? '-',
                $panel->get('chair')?->assessor_name_snapshot ?? '-',
                $internals->get(0, '-'),
                $internals->get(1, '-'),
                $session->externalScore->examinerLink?->examiner_name ?? '-',
                $status,
            ];
        })->all();

        return [
            'title' => self::TITLE,
            'rows' => $rows,
            'headings' => self::HEADINGS,
            'query' => ($programId ? ['program_id' => $programId] : []) + array_filter($filters, fn ($value) => filled($value)),
            'metadata' => [
                'Program' => $programId ? (PkpaProgram::find($programId)?->code ?? '-') : 'Semua program',
                'Tanggal sidang' => $filters['date'] ?? 'Semua tanggal',
                'Filter status' => match ($filters['status'] ?? '') {
                    'verified' => 'Jadwal Tampil',
                    'draft' => 'Draf',
                    default => 'Semua status',
                },
                'Cari mahasiswa' => filled($filters['q'] ?? '') ? trim($filters['q']) : '-',
                'Jadwal tampil' => $verified.' sesi',
                'Masih draf' => ($sessions->count() - $verified).' sesi',
            ],
        ];
    }
}
