<?php

namespace App\Http\Controllers\Management;

use App\Http\Controllers\Controller;
use App\Models\PkpaAssessmentComponent;
use App\Models\PkpaAssessmentRubric;
use App\Models\PkpaAssessmentRubricCriterion;
use App\Models\PkpaAssessmentScheme;
use App\Models\PkpaGradeRelease;
use App\Models\PkpaPracticeDomain;
use App\Models\PkpaProgram;
use App\Models\PkpaProgramDomain;
use App\Models\PkpaRotationAssessment;
use App\Models\PkpaRotationComponentScore;
use App\Models\PkpaRotationGradeResult;
use App\Models\PkpaRotationRun;
use App\Services\PkpaApotekAssessmentService;
use App\Services\PkpaAssessmentSchemeService;
use App\Services\PkpaAuditService;
use App\Services\PkpaPreceptorLinkService;
use App\Services\PkpaRotationAssessmentService;
use App\Support\PkpaPreceptorAssessment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PkpaAssessmentController extends Controller
{
    public function __construct(
        private readonly PkpaAssessmentSchemeService $schemes,
        private readonly PkpaRotationAssessmentService $assessments,
        private readonly PkpaApotekAssessmentService $guideAssessments
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'tab' => ['nullable', 'in:grades,prepare,schemes'],
            'program_id' => ['nullable', 'integer', 'min:1'],
            'domain_id' => ['nullable', 'integer', 'min:1'],
            'q' => ['nullable', 'string', 'max:120'],
        ]);
        $tab = $filters['tab'] ?? 'grades';
        $byVenue = fn (Builder $query) => $query
            ->when($filters['program_id'] ?? null, fn ($q, $program) => $q->where('pkpa_program_id', $program))
            ->when($filters['domain_id'] ?? null, fn ($q, $domain) => $q->where('practice_domain_id', $domain));
        $runFilter = fn (Builder $query) => $byVenue($query)
            ->when(filled($filters['q'] ?? null), fn ($q) => $q->whereHas('enrollment', fn ($student) => $student->where(fn ($student) => $student
                ->where('student_name_snapshot', 'like', '%'.trim($filters['q']).'%')
                ->orWhere('student_number', 'like', '%'.trim($filters['q']).'%'))));
        $assessmentQuery = PkpaRotationAssessment::whereHas('rotationRun', $runFilter);
        $pending = $runFilter(PkpaRotationRun::query())->whereNull('cancelled_at')
            ->whereNotIn('status', ['cancelled', 'superseded'])->whereDoesntHave('rotationAssessment');

        return view('management.pkpa-assessments.index', [
            'tab' => $tab,
            'filters' => $filters,
            'pendingVenues' => $tab === 'grades' ? (clone $pending)
                ->with(['practiceDomain', 'practiceDomainOption', 'practiceSite.practiceDomainOption', 'program'])
                ->get()->groupBy(fn ($run) => $run->program?->code.' / '.$run->assessmentVenue()) : collect(),
            'programs' => PkpaProgram::latest('id')->get(['id', 'code']),
            'domains' => PkpaPracticeDomain::orderBy('sort_order')->get(['id', 'name']),
            'programDomains' => $tab !== 'grades' ? $byVenue(PkpaProgramDomain::with(['program', 'practiceDomain', 'activeAssessmentScheme']))->get() : collect(),
            'schemes' => $tab === 'schemes' ? PkpaAssessmentScheme::with('programDomain.practiceDomain', 'components')
                ->whereHas('programDomain', $byVenue)->latest('id')->paginate(15)->withQueryString() : null,
            'assessments' => $tab === 'grades' ? (clone $assessmentQuery)
                ->with(['scheme', 'rotationRun.enrollment', 'rotationRun.practiceDomain', 'rotationRun.practiceDomainOption', 'rotationRun.practiceSite.practiceDomainOption', 'componentScores.assessor', 'gradeResult'])
                ->latest('id')->paginate(15)->withQueryString() : null,
            'runs' => $tab === 'prepare' ? $pending->with([
                'enrollment', 'practiceDomain', 'practiceDomainOption', 'practiceSite.practiceDomainOption', 'requirement.programDomain.activeAssessmentScheme',
                'academicReadinessReviews' => fn ($q) => $q->latest('reviewed_at')->limit(1),
            ])->latest('id')->paginate(15)->withQueryString() : null,
            'summary' => $tab === 'grades' ? [
                'Formulir penilaian' => (clone $assessmentQuery)->count(),
                'Isian lengkap' => (clone $assessmentQuery)->where('completion_status', 'complete')->count(),
                'Dirilis ke mahasiswa' => (clone $assessmentQuery)->whereHas('gradeResult', fn ($q) => $q->where('result_status', 'released'))->count(),
            ] : [],
        ]);
    }

    public function recordPreceptorScore(Request $request, PkpaRotationComponentScore $score): RedirectResponse
    {
        abort_unless($score->assessor?->assessor_type === 'field_supervisor', 403);
        if (PkpaPreceptorAssessment::supports($score)) {
            throw ValidationException::withMessages(['assessment' => 'Gunakan form rubrik preseptor agar setiap butir penilaian tercatat.']);
        }
        $data = $request->validate([
            'raw_score' => ['required', 'numeric', 'min:0'],
            'comments' => ['required', 'string', 'max:1500'],
        ]);
        DB::transaction(function () use ($score, $data, $request) {
            $locked = PkpaRotationComponentScore::whereKey($score->id)->lockForUpdate()->firstOrFail();
            $this->assessments->saveDirectScore($locked, $data['raw_score'], $data['comments'], $request->user());
            $locked->update(['source_summary' => [
                'method' => 'manual_coordinator',
                'recorded_by_core_user_id' => $request->user()->core_user_id,
                'recorded_at' => now()->toIso8601String(),
                'basis' => $data['comments'],
            ]]);
            $this->assessments->submitScore($locked->fresh(), $request->user());
        });
        app(PkpaPreceptorLinkService::class)->closeForScore($score);

        return back()->with('status', 'Nilai preseptor dicatat oleh koordinator dan dikunci.');
    }

    public function showScore(Request $request, PkpaRotationComponentScore $score)
    {
        abort_unless(in_array($score->assessor?->assessor_type, ['field_supervisor', 'internal_supervisor'], true), 404);
        $score->loadMissing(['assessment.scheme', 'assessment.gradeResult', 'assessment.rotationRun.enrollment', 'assessment.rotationRun.practiceDomain',
            'assessment.rotationRun.practiceSite', 'assessment.rotationRun.academicReadinessReviews', 'component', 'assessor']);
        $score->assessor->setRelation('assessment', $score->assessment);

        return response()->view($request->boolean('panel') ? 'management.pkpa-assessments.score-panel' : 'management.pkpa-assessments.score', [
            'score' => $score,
            'usesGuide' => PkpaPreceptorAssessment::supports($score),
            'attendanceSummary' => PkpaPreceptorAssessment::keyFor($score->assessment->rotationRun) === 'APT'
                && $score->assessor->assessor_type === 'field_supervisor' ? $this->guideAssessments->attendanceSummary($score) : null,
        ], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function saveScore(Request $request, PkpaRotationComponentScore $score)
    {
        return $this->recordScore($request, $score, false);
    }

    public function submitScore(Request $request, PkpaRotationComponentScore $score)
    {
        return $this->recordScore($request, $score, true);
    }

    private function recordScore(Request $request, PkpaRotationComponentScore $score, bool $submit)
    {
        abort_unless(in_array($score->assessor?->assessor_type, ['field_supervisor', 'internal_supervisor'], true), 403);
        $data = $request->validate([
            'score_version' => ['sometimes', 'required', 'integer', 'min:0'],
            'criteria' => ['nullable', 'array'], 'criteria.*' => ['nullable', 'integer', 'between:1,5'],
            'raw_score' => ['nullable', 'numeric', 'min:0'],
            'overall_comments' => ['nullable', 'string', 'max:5000'],
            'strengths' => ['nullable', 'string', 'max:5000'], 'improvements' => ['nullable', 'string', 'max:5000'],
            'development_suggestions' => ['nullable', 'string', 'max:5000'],
            'recommendations' => ['nullable', 'array'],
            'recommendations.competency_met' => ['nullable', 'in:yes,no'],
            'recommendations.portfolio_accepted' => ['nullable', 'in:yes,no'],
            'recommendations.final_exam_recommended' => ['nullable', 'in:yes,no'],
            'recording_basis' => ['required', 'string', 'max:1500'],
        ]);
        DB::transaction(function () use ($score, $data, $request, $submit) {
            $locked = PkpaRotationComponentScore::whereKey($score->id)->lockForUpdate()->firstOrFail();
            if (isset($data['score_version']) && (int) $data['score_version'] !== (int) $locked->row_version) {
                throw ValidationException::withMessages(['score' => 'Nilai sudah berubah sejak formulir dibuka. Muat ulang formulir sebelum menyimpan.']);
            }
            $usesGuide = PkpaPreceptorAssessment::supports($locked);
            if ($usesGuide) {
                $saved = $this->guideAssessments->save($locked, $data, $request->user());
            } else {
                if (! isset($data['raw_score'])) {
                    throw ValidationException::withMessages(['raw_score' => 'Nilai wajib diisi.']);
                }
                $saved = $this->assessments->saveDirectScore($locked, (string) $data['raw_score'], $data['overall_comments'] ?? null, $request->user());
            }
            $saved->update(['source_summary' => array_merge($saved->source_summary ?? [], [
                'method' => 'manual_coordinator', 'recorded_by_core_user_id' => $request->user()->core_user_id,
                'recorded_at' => now()->toIso8601String(), 'basis' => $data['recording_basis'],
                'assessor_name' => $saved->assessor->name_snapshot, 'assessor_core_user_id' => $saved->assessor->core_user_id,
            ])]);
            app(PkpaAuditService::class)->record($request->user(), 'pkpa_assessment_recorded_on_behalf', $saved, null, [
                'assessor_type' => $saved->assessor->assessor_type, 'assessor_name' => $saved->assessor->name_snapshot,
                'assessor_core_user_id' => $saved->assessor->core_user_id, 'recording_basis' => $data['recording_basis'],
                'raw_score' => $saved->raw_score,
            ]);
            if ($submit) {
                if ($usesGuide) {
                    $this->guideAssessments->submit($saved, $request->user());
                } else {
                    $this->assessments->submitScore($saved, $request->user());
                }
            }
        });
        if ($submit && $score->assessor->assessor_type === 'field_supervisor') {
            app(PkpaPreceptorLinkService::class)->closeForScore($score);
        }

        $message = $submit ? 'Penilaian dicatat atas nama penilai dan dikunci.' : 'Draf penilaian disimpan.';
        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'final' => $submit]);
        }

        return redirect()->route('management.pkpa-assessments.scores.show', ['score' => $score] + $request->only('program_id', 'domain_id', 'q', 'page', 'from'))
            ->with('status', $message);
    }

    public function storeScheme(Request $request, PkpaProgramDomain $programDomain): RedirectResponse
    {
        $this->schemes->createScheme($programDomain, $request->validate([
            'code' => ['required', 'string', 'max:80'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'maximum_score' => ['nullable', 'numeric', 'min:1'],
            'minimum_passing_score' => ['nullable', 'numeric', 'min:0'],
            'rounding_precision' => ['nullable', 'integer', 'min:0', 'max:4'],
            'rounding_mode' => ['nullable', 'in:half_up,half_even,floor,ceil'],
        ]), $request->user());

        return back()->with('status', 'Skema penilaian dibuat.');
    }

    public function storeComponent(Request $request, PkpaAssessmentScheme $scheme): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:80'],
            'name' => ['required', 'string', 'max:255'],
            'component_type' => ['required', 'string', 'max:80'],
            'assessor_type' => ['required', 'in:field_supervisor,internal_supervisor,coordinator,system,multiple'],
            'calculation_method' => ['required', 'in:rubric,direct_score,completion_percentage,binary_completion,derived'],
            'weight_percentage' => ['required', 'numeric', 'min:0'],
            'maximum_raw_score' => ['required', 'numeric', 'min:1'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);
        $data['status'] = 'active';
        $data['is_required'] = $request->boolean('is_required', true);
        $this->schemes->saveComponent($scheme, $data, $request->user());

        return back()->with('status', 'Komponen penilaian disimpan.');
    }

    public function storeRubric(Request $request, PkpaAssessmentComponent $component): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:80'],
            'name' => ['required', 'string', 'max:255'],
            'scoring_method' => ['required', 'in:weighted_criteria,sum_criteria,average_criteria,level_points'],
            'maximum_score' => ['required', 'numeric', 'min:1'],
        ]);
        $data['status'] = 'active';
        $this->schemes->saveRubric($component, $data, $request->user());

        return back()->with('status', 'Rubrik disimpan.');
    }

    public function storeCriterion(Request $request, PkpaAssessmentRubric $rubric): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:80'],
            'name' => ['required', 'string', 'max:255'],
            'weight_percentage' => ['required', 'numeric', 'min:0'],
            'maximum_points' => ['required', 'numeric', 'min:0'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);
        $data['status'] = 'active';
        $data['is_required'] = $request->boolean('is_required', true);
        $this->schemes->saveCriterion($rubric, $data, $request->user());

        return back()->with('status', 'Kriteria rubrik disimpan.');
    }

    public function storeLevel(Request $request, PkpaAssessmentRubricCriterion $criterion): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:80'],
            'label' => ['required', 'string', 'max:255'],
            'points' => ['required', 'numeric', 'min:0'],
            'minimum_value' => ['nullable', 'numeric'],
            'maximum_value' => ['nullable', 'numeric'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);
        $data['status'] = 'active';
        $this->schemes->saveLevel($criterion, $data, $request->user());

        return back()->with('status', 'Level rubrik disimpan.');
    }

    public function activateScheme(Request $request, PkpaAssessmentScheme $scheme): RedirectResponse
    {
        $this->schemes->activate($scheme, $request->user());

        return back()->with('status', 'Skema penilaian diaktifkan.');
    }

    public function createAssessment(Request $request, PkpaRotationRun $run): RedirectResponse
    {
        $this->assessments->createFromRun($run, $request->user());

        return back()->with('status', 'Assessment wahana dibuat.');
    }

    public function prepareAssessments(Request $request, PkpaProgramDomain $programDomain): RedirectResponse
    {
        $programDomain->loadMissing(['practiceDomain', 'activeAssessmentScheme']);
        if (! $programDomain->activeAssessmentScheme) {
            throw ValidationException::withMessages(['scheme' => 'Aktifkan skema penilaian wahana ini terlebih dahulu.']);
        }

        $created = 0;
        $skipped = 0;
        $runs = PkpaRotationRun::query()
            ->where('pkpa_program_id', $programDomain->pkpa_program_id)
            ->where('practice_domain_id', $programDomain->practice_domain_id)
            ->whereHas('requirement', fn ($q) => $q->where('pkpa_program_domain_id', $programDomain->id))
            ->whereNotIn('status', ['cancelled', 'superseded'])
            ->whereNull('cancelled_at')
            ->whereDoesntHave('rotationAssessment')
            ->get();

        foreach ($runs as $run) {
            try {
                $this->assessments->createFromRun($run, $request->user());
                $created++;
            } catch (ValidationException) {
                $skipped++;
            }
        }

        return back()->with('status', "Penilaian {$programDomain->practiceDomain?->name} disiapkan untuk {$created} mahasiswa. {$skipped} mahasiswa belum siap dan dilewati.");
    }

    public function moderate(Request $request, PkpaRotationAssessment $assessment): RedirectResponse
    {
        $this->assessments->moderate($assessment, $request->validate([
            'reason' => ['required', 'string'],
            'final_total_score' => ['nullable', 'numeric', 'min:0'],
            'moderation_type' => ['nullable', 'string', 'max:60'],
            'review_notes' => ['nullable', 'string'],
        ]), $request->user());

        return back()->with('status', 'Moderasi nilai dicatat.');
    }

    public function finalize(Request $request, PkpaRotationAssessment $assessment): RedirectResponse
    {
        $this->assessments->finalize($assessment, $request->user());

        return back()->with('status', 'Nilai wahana difinalisasi.');
    }

    public function release(Request $request, PkpaRotationGradeResult $result): RedirectResponse
    {
        $this->assessments->release($result, $request->user());

        return back()->with('status', 'Nilai wahana dirilis ke mahasiswa.');
    }

    public function withdraw(Request $request, PkpaGradeRelease $release): RedirectResponse
    {
        $this->assessments->withdrawRelease($release, $request->validate(['reason' => ['required', 'string']])['reason'], $request->user());

        return back()->with('status', 'Release nilai ditarik.');
    }

    public function export()
    {
        $assessments = PkpaRotationAssessment::with(['rotationRun.enrollment', 'rotationRun.practiceDomain', 'rotationRun.practiceSite', 'componentScores.assessor', 'gradeResult'])->get();

        return response()->streamDownload(function () use ($assessments) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Rekap Penilaian Per Wahana PKPA - MY PKPA']);
            fputcsv($handle, [
                'Mahasiswa', 'NPM', 'Core ID', 'Wahana', 'Tempat',
                'Nilai Preseptor', 'Status Preseptor', 'Sikap Profesional', 'Kompetensi Teknis', 'Kemampuan Klinis', 'Komunikasi & Administrasi',
                'Nilai Pembimbing Dalam', 'Status Pembimbing Dalam', 'Portofolio', 'Studi Kasus', 'Presentasi/Seminar', 'Sikap Akademik',
                'Rekomendasi Preseptor', 'Rekomendasi Pembimbing Dalam', 'Status Assessment', 'Completion', 'Nilai Akhir', 'Release',
            ]);
            foreach ($assessments as $assessment) {
                $field = $assessment->componentScores->first(fn ($score) => $score->assessor?->assessor_type === 'field_supervisor');
                $internal = $assessment->componentScores->first(fn ($score) => $score->assessor?->assessor_type === 'internal_supervisor');
                fputcsv($handle, [
                    $assessment->rotationRun?->studentDisplayName(),
                    $assessment->rotationRun?->enrollment?->student_number,
                    $assessment->rotationRun?->student_core_user_id,
                    $assessment->rotationRun?->practiceDomain?->name,
                    $assessment->rotationRun?->practiceSite?->name,
                    $field?->raw_score ?? '-',
                    $field?->status ?? '-',
                    $this->sectionScore($field, 'professional'),
                    $this->sectionScore($field, 'technical'),
                    $this->sectionScore($field, 'clinical'),
                    $this->sectionScore($field, 'communication'),
                    $internal?->raw_score ?? '-',
                    $internal?->status ?? '-',
                    $this->sectionScore($internal, 'portfolio'),
                    $this->sectionScore($internal, 'case_report'),
                    $this->sectionScore($internal, 'presentation'),
                    $this->sectionScore($internal, 'academic_attitude'),
                    $this->recommendationSummary($field),
                    $this->recommendationSummary($internal),
                    $assessment->status,
                    $assessment->completion_status,
                    $assessment->gradeResult?->final_score ?? '-',
                    $assessment->grade_release_status,
                ]);
            }
            fclose($handle);
        }, 'rekap_penilaian_wahana_pkpa_'.now()->format('Ymd_His').'.csv', ['Content-Type' => 'text/csv']);
    }

    private function sectionScore($score, string $sectionCode): string|float
    {
        $section = collect(data_get($score?->source_summary, 'sections', []))->firstWhere('code', $sectionCode);

        return $section['score'] ?? '-';
    }

    private function recommendationSummary($score): string
    {
        $labels = [
            'competency_met' => 'Kompetensi',
            'portfolio_accepted' => 'Portofolio',
            'final_exam_recommended' => 'Ujian/Seminar',
        ];

        return collect($labels)->map(function (string $label, string $key) use ($score) {
            $value = data_get($score?->source_summary, 'recommendations.'.$key);

            return $label.': '.match ($value) {
                'yes' => 'Ya',
                'no' => 'Tidak',
                default => '-',
            };
        })->implode('; ');
    }
}
