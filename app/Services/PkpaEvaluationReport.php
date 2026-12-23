<?php

namespace App\Services;

use App\Models\PkpaCompreSession;
use App\Models\PkpaEnrollment;
use App\Models\PkpaProgram;
use App\Models\PkpaRotationRun;
use App\Support\PkpaComprePolicy;
use App\Support\PkpaPreceptorAssessment;
use Illuminate\Support\Collection;

class PkpaEvaluationReport
{
    public const SOURCES = ['field_supervisor' => 'Preseptor', 'internal_supervisor' => 'Pembimbing'];
    public const STAGES = ['I', 'II'];

    public function rows(?PkpaProgram $program, string $search): Collection
    {
        if (! $program) {
            return collect();
        }

        $students = PkpaEnrollment::where('pkpa_program_id', $program->id)
            ->whereIn('status', ['active', 'on_hold', 'completed'])
            ->when($search !== '', fn ($query) => $query->where(fn ($q) => $q
                ->where('student_name_snapshot', 'like', '%'.$search.'%')
                ->orWhere('student_number', 'like', '%'.$search.'%')))
            ->orderBy('student_name_snapshot')->orderBy('id')->get(['id', 'student_name_snapshot', 'student_number']);

        $runs = PkpaRotationRun::where('pkpa_program_id', $program->id)
            ->whereIn('pkpa_enrollment_id', $students->modelKeys())
            ->whereNull('cancelled_at')->whereNotIn('status', ['cancelled', 'superseded'])
            ->with(['practiceDomain', 'practiceDomainOption', 'practiceSite.practiceDomainOption', 'rotationAssessment.componentScores.assessor'])
            ->orderBy('id')->get()->groupBy('pkpa_enrollment_id');

        $sessions = PkpaCompreSession::verified()->whereIn('pkpa_enrollment_id', $students->modelKeys())
            ->whereIn('stage', self::STAGES)->with('internalScores', 'externalScore')->get()->groupBy('pkpa_enrollment_id');

        return $students->map(function ($student) use ($runs, $sessions) {
            $marks = [];
            foreach ($runs->get($student->id, []) as $run) {
                $code = PkpaPreceptorAssessment::keyFor($run) ?? $run->practiceDomain?->code;
                $venue = in_array($code, ['PKM', 'DINKES', 'LOKAPOM'], true) ? 'PEM' : $code;
                foreach ($run->rotationAssessment?->componentScores ?? [] as $score) {
                    $assessor = $score->assessor;
                    if (! isset(self::SOURCES[$assessor?->assessor_type]) || $assessor->status === 'replaced'
                        || ! in_array($score->status, PkpaPreceptorAssessment::FINAL_STATES, true) || $score->raw_score === null) {
                        continue;
                    }

                    // Multiple components or placements must stay separate until weights are agreed.
                    $marks[$assessor->assessor_type][$venue][] = (float) $score->raw_score;
                }
            }
            $exams = [];
            foreach ($sessions->get($student->id, []) as $session) {
                $exams[$session->stage] = [
                    'session' => $session,
                    'total' => PkpaComprePolicy::summary($session)['numeric'] ?? null,
                    'sent' => $session->internalScores->where('status', 'submitted')->count()
                        + (int) ($session->externalScore?->status === 'submitted'),
                ];
            }

            return compact('student', 'marks', 'exams');
        });
    }

    public function table(Collection $rows, bool $compact): array
    {
        $headings = ['Mahasiswa', 'NIM'];
        foreach (PkpaPortfolioUploadReport::WAHANA as $code => $name) {
            foreach (self::SOURCES as $source => $label) {
                $headings[] = $compact ? $code.' '.($source === 'field_supervisor' ? 'PR' : 'PD') : $name.' - '.$label;
            }
        }
        $headings[] = 'Sidang I';
        $headings[] = 'Sidang II';

        $data = [];
        foreach ($rows as $row) {
            $line = [$row['student']->student_name_snapshot, $row['student']->student_number];
            foreach (PkpaPortfolioUploadReport::WAHANA as $code => $name) {
                foreach (self::SOURCES as $source => $label) {
                    $values = $row['marks'][$source][$code] ?? [];
                    $line[] = count($values) > 1 ? implode(' / ', $values) : ($values[0] ?? null);
                }
            }
            foreach (self::STAGES as $stage) {
                $line[] = $row['exams'][$stage]['total'] ?? null;
            }
            $data[] = $line;
        }

        return [$headings, $data];
    }
}
