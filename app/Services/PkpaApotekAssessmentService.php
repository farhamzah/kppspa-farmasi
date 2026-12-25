<?php

namespace App\Services;

use App\Models\PkpaPreceptorAssessmentLink;
use App\Models\PkpaRotationComponentScore;
use App\Models\User;
use App\Support\PkpaApotekAssessment;
use App\Support\PkpaPreceptorAssessment;
use App\Support\PkpaSupervisorRubric;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PkpaApotekAssessmentService
{
    public function __construct(
        private readonly PkpaRotationAssessmentService $assessments,
        private readonly PkpaRotationProgressService $progress
    ) {}

    public function save(PkpaRotationComponentScore $score, array $data, User|PkpaPreceptorAssessmentLink $actor): PkpaRotationComponentScore
    {
        return DB::transaction(function () use ($score, $data, $actor) {
            $locked = PkpaRotationComponentScore::whereKey($score->id)->lockForUpdate()->firstOrFail();

            return $this->saveRubric($locked, $data, $actor);
        });
    }

    private function saveRubric(PkpaRotationComponentScore $score, array $data, User|PkpaPreceptorAssessmentLink $actor): PkpaRotationComponentScore
    {
        $score->loadMissing(['assessment.rotationRun.practiceDomain', 'assessment.rotationRun.requirement', 'component', 'assessor']);
        $this->ensureGuide($score);

        $assessorType = (string) $score->assessor?->assessor_type;
        $key = PkpaPreceptorAssessment::keyFor($score->assessment->rotationRun);
        $sections = PkpaPreceptorAssessment::sectionsFor($score);
        $definitions = collect($sections)->flatMap(fn ($section) => $section['criteria']);
        $submitted = collect($data['criteria'] ?? []);
        $pbfSupervisor = $key === 'PBF' && $assessorType === 'internal_supervisor';
        if ($pbfSupervisor && ! $submitted->only($definitions->pluck('code')->all())->contains(fn ($value) => $value !== null)) {
            throw ValidationException::withMessages(['criteria' => 'Isi minimal satu skor rubrik pembimbing PBF sebelum menyimpan draf.']);
        }
        $attendance = $assessorType === 'field_supervisor' && PkpaPreceptorAssessment::keyFor($score->assessment->rotationRun) === 'APT'
            ? $this->attendanceSummary($score)
            : null;

        $criterionScores = $definitions->mapWithKeys(function (array $criterion) use ($submitted, $attendance) {
            $value = $criterion['automatic']
                ? ($attendance['score'] ?? null)
                : $submitted->get($criterion['code']);

            if ($value !== null && (! is_numeric($value) || (float) $value !== (float) (int) $value || (int) $value < 1 || (int) $value > 5)) {
                throw ValidationException::withMessages([
                    'criteria.'.$criterion['code'] => 'Skor harus berada pada rentang 1 sampai 5.',
                ]);
            }

            return [$criterion['code'] => $value === null ? null : (int) $value];
        });

        $total = $definitions->sum(function (array $criterion) use ($criterionScores) {
            $value = $criterionScores->get($criterion['code']);

            return $value === null ? 0 : ($criterion['weight'] * $value / 5);
        });

        $sections = collect($sections)->map(function (array $section) use ($criterionScores) {
            $earned = collect($section['criteria'])->sum(function (array $criterion) use ($criterionScores) {
                $value = $criterionScores->get($criterion['code']);

                return $value === null ? 0 : ($criterion['weight'] * $value / 5);
            });

            return [
                'code' => $section['code'],
                'title' => $section['title'],
                'weight' => $section['weight'],
                'score' => round($earned, 2),
            ];
        })->values()->all();

        $saved = $this->assessments->saveDirectScore(
            $score,
            number_format($total, 4, '.', ''),
            $data['overall_comments'] ?? null,
            $actor
        );

        $saved->update(['source_summary' => [
            ...($actor instanceof PkpaPreceptorAssessmentLink ? ['method' => 'preceptor_link', 'preceptor_link_id' => $actor->id] : []),
            'format' => 'guide_assessment_rubric',
            'version' => $key === 'APT' ? PkpaApotekAssessment::VERSION : ($assessorType === 'field_supervisor' ? PkpaPreceptorAssessment::VERSION : PkpaSupervisorRubric::VERSION),
            'rubric_key' => $key,
            'reference' => match (true) {
                $assessorType === 'field_supervisor' => PkpaPreceptorAssessment::reference($key),
                $pbfSupervisor => PkpaSupervisorRubric::PBF_REFERENCE,
                default => 'Panduan PKPA 2026, Lampiran '.PkpaSupervisorRubric::APPENDICES[$key].' - Pembimbing Dalam '.PkpaPreceptorAssessment::name($key),
            },
            'assessor_type' => $assessorType,
            'criteria' => $criterionScores->all(),
            ...($pbfSupervisor ? ['criterion_notes' => collect($data['criterion_notes'] ?? [])
                ->only($criterionScores->keys()->all())->filter(fn ($note) => filled($note))->all()] : []),
            'sections' => $sections,
            'attendance' => $attendance,
            'feedback' => [
                'strengths' => trim((string) ($data['strengths'] ?? '')),
                'improvements' => trim((string) ($data['improvements'] ?? '')),
                'development_suggestions' => trim((string) ($data['development_suggestions'] ?? '')),
            ],
            'recommendations' => [
                'competency_met' => $data['recommendations']['competency_met'] ?? null,
                'portfolio_accepted' => $data['recommendations']['portfolio_accepted'] ?? null,
                'final_exam_recommended' => $data['recommendations']['final_exam_recommended'] ?? null,
            ],
            'completed_criteria' => $criterionScores->filter(fn ($value) => $value !== null)->count(),
            'total_criteria' => $definitions->count(),
            'calculated_score' => round($total, 2),
            'updated_at' => now()->toIso8601String(),
        ]]);

        return $saved->fresh();
    }

    public function submit(PkpaRotationComponentScore $score, User|PkpaPreceptorAssessmentLink $actor): PkpaRotationComponentScore
    {
        $score->refresh()->loadMissing('assessor');
        $summary = $score->source_summary ?? [];
        $missingCriteria = (int) data_get($summary, 'completed_criteria', 0) < (int) data_get($summary, 'total_criteria', 1);
        $recommendations = collect(data_get($summary, 'recommendations', []));

        if ($missingCriteria || $recommendations->count() !== 3 || $recommendations->contains(fn ($value) => ! in_array($value, ['yes', 'no'], true))) {
            throw ValidationException::withMessages([
                'assessment' => 'Lengkapi seluruh skor rubrik dan tiga rekomendasi sebelum nilai dikirim dan dikunci.',
            ]);
        }

        return $this->assessments->submitScore($score, $actor);
    }

    public function saveAndSubmit(PkpaRotationComponentScore $score, array $data, User $actor): PkpaRotationComponentScore
    {
        return DB::transaction(function () use ($score, $data, $actor) {
            $locked = PkpaRotationComponentScore::whereKey($score->id)->lockForUpdate()->firstOrFail();
            $saved = $this->saveRubric($locked, $data, $actor);

            return $this->submit($saved, $actor);
        });
    }

    public function attendanceSummary(PkpaRotationComponentScore $score): array
    {
        $score->loadMissing('assessment.rotationRun.requirement', 'assessment.rotationRun.currentAssignment.availabilityPeriod');
        $run = $score->assessment->rotationRun;
        $rule = $this->progress->ruleFor($run);
        $availability = $run->currentAssignment?->availabilityPeriod;
        $approvedRecords = $run->attendanceRecords()
            ->where('submission_status', 'approved')
            ->get(['attendance_type', 'check_in_time']);
        $approved = $approvedRecords->count();
        $presentRecords = $approvedRecords->where('attendance_type', 'present');
        $present = $presentRecords->count();
        $expected = $rule?->attendance_required
            ? $this->operationalDays($run->scheduled_start_date, $run->scheduled_end_date, $availability?->operational_days)
            : 0;
        if ($expected === 0 && $approved > 0) {
            $expected = $approved;
        }
        $missing = max(0, $expected - $present);
        $startTime = $availability?->daily_start_time;
        $late = filled($startTime)
            ? $presentRecords->filter(fn ($record) => filled($record->check_in_time) && $record->check_in_time > $startTime)->count()
            : 0;
        $scoreValue = match (true) {
            $expected === 0 => 1,
            $missing > 0 => 1,
            blank($startTime) => 5,
            $late === 0 => 5,
            $late === 1 => 4,
            $late <= 3 => 3,
            default => 2,
        };

        return [
            'expected_days' => $expected,
            'approved_records' => $approved,
            'present_days' => $present,
            'missing_days' => $missing,
            'late_days' => $late,
            'schedule_start_time' => $startTime,
            'scoring_basis' => filled($startTime) ? 'attendance_and_punctuality' : 'attendance_completeness',
            'percentage' => $expected > 0 ? round(min(100, ($present / $expected) * 100), 2) : 0,
            'score' => $scoreValue,
            'generated_at' => now()->toIso8601String(),
        ];
    }

    private function ensureGuide(PkpaRotationComponentScore $score): void
    {
        if (! PkpaPreceptorAssessment::supports($score)) {
            throw ValidationException::withMessages(['assessment' => 'Rubrik panduan belum tersedia untuk wahana atau jenis penilai ini.']);
        }
    }

    private function operationalDays($start, $end, ?array $operationalDays): int
    {
        if (! $start || ! $end || $end < $start) {
            return 0;
        }

        $days = collect($operationalDays ?: ['monday', 'tuesday', 'wednesday', 'thursday', 'friday']);

        return collect(CarbonPeriod::create($start, $end))
            ->filter(fn ($date) => $days->contains(strtolower($date->englishDayOfWeek)))
            ->count();
    }
}
