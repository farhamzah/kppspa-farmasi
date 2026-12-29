<?php

namespace App\Services;

use App\Models\PkpaCompreSession;
use App\Models\PkpaProgram;
use App\Models\PkpaRotationRun;
use App\Support\PkpaPreceptorAssessment;
use Illuminate\Support\Collection;

class PkpaPendingEvaluationReport
{
    public const COLUMNS = ['Mahasiswa', 'NIM', 'Proses / Wahana', 'Penilai', 'Status', 'Tindak lanjut'];

    public function rows(?PkpaProgram $program, string $search): Collection
    {
        if (! $program) return collect();
        $student = fn ($q) => $q->whereIn('status', ['active', 'on_hold', 'completed'])
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('student_name_snapshot', 'like', '%'.$search.'%')->orWhere('student_number', 'like', '%'.$search.'%')));
        $rows = collect();
        $runs = PkpaRotationRun::where('pkpa_program_id', $program->id)
            ->whereNull('cancelled_at')->whereNotIn('status', ['cancelled', 'superseded'])
            ->whereHas('enrollment', $student)
            ->with(['enrollment', 'practiceDomain', 'practiceDomainOption', 'practiceSite.practiceDomainOption',
                'rotationAssessment.scheme.components', 'rotationAssessment.componentScores.assessor'])->get();
        foreach ($runs as $run) {
            $prefix = [$run->enrollment->student_name_snapshot, $run->enrollment->student_number, $run->assessmentVenue()];
            $assessment = $run->rotationAssessment;
            if (! $assessment) {
                $rows->push([...$prefix, 'Koordinator', 'Formulir belum tersedia', 'Siapkan formulir dan penugasan penilai.']);
                continue;
            }
            $scores = $assessment->componentScores->filter(fn ($score) => $score->assessor && $score->assessor->status !== 'replaced');
            foreach ($assessment->scheme?->components ?? [] as $component) {
                if ($component->status === 'active' && ! $scores->contains('pkpa_assessment_component_id', $component->id)) {
                    $rows->push([...$prefix, 'Koordinator', 'Penugasan belum tersedia', 'Periksa penilai komponen '.$component->name.'.']);
                }
            }
            foreach ($scores as $score) {
                if (in_array($score->status, PkpaPreceptorAssessment::FINAL_STATES, true) && $score->raw_score !== null) continue;
                $assessor = $score->assessor;
                $label = PkpaEvaluationReport::SOURCES[$assessor->assessor_type] ?? $assessor->assessor_type;
                $status = $score->status === 'draft' ? 'Draf belum dikirim' : 'Belum dinilai';
                $action = $run->assessmentBlockReason() ?: 'Lengkapi dan kirim nilai '.$score->component_name_snapshot.'.';
                if ($assessor->assessor_type === 'internal_supervisor' && blank($assessor->core_user_id)) {
                    $status = 'Penugasan perlu diperiksa';
                    $action = 'Hubungkan penilai dengan akun Pembimbing Dalam.';
                }
                $rows->push([...$prefix, $label.' - '.($assessor->name_snapshot ?: 'Belum ditentukan'), $status, $action]);
            }
        }
        $sessions = PkpaCompreSession::whereHas('enrollment', fn ($q) => $student($q)->where('pkpa_program_id', $program->id))
            ->with(['enrollment', 'internalScores', 'externalScore.examinerLink'])->get();
        foreach ($sessions as $session) {
            $prefix = [$session->enrollment->student_name_snapshot, $session->enrollment->student_number,
                'Sidang '.$session->stage.' / '.$session->starts_at->format('d/m/Y H:i')];
            if (! data_get($session->eligibility_snapshot, 'verified_at')) {
                $rows->push([...$prefix, 'Koordinator', 'Jadwal masih draf', 'Periksa kelengkapan persyaratan dan ajukan sidang.']);
                continue;
            }
            $scores = $session->internalScores->concat($session->externalScore ? [$session->externalScore] : []);
            if ($scores->count() < 4) $rows->push([...$prefix, 'Koordinator', 'Tim penilai belum lengkap', 'Periksa penugasan ketua dan penguji.']);
            foreach ($scores as $score) {
                if ($score->status === 'submitted' && $score->total !== null) continue;
                $name = $score->assessor_name_snapshot ?: $score->examinerLink?->examiner_name;
                $rows->push([...$prefix, $name ?: 'Penilai belum ditentukan',
                    $score->total !== null || ! empty($score->scores) ? 'Draf belum dikirim' : 'Belum dinilai',
                    'Lengkapi dan finalkan nilai sidang.']);
            }
        }

        return $rows->sortBy(fn ($row) => $row[0].'|'.$row[2].'|'.$row[3])->values();
    }
}
