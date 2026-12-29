<?php

namespace App\Http\Controllers;

use App\Models\PkpaRotationComponentScore;
use App\Models\PkpaRotationRun;
use App\Services\PkpaApotekAssessmentService;
use App\Services\PkpaPreceptorLinkService;
use App\Services\PkpaRotationAssessmentService;
use App\Support\PkpaPreceptorAssessment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

abstract class PkpaSupervisorAssessmentController extends Controller
{
    protected const TYPE = 'internal';

    public function __construct(
        private readonly PkpaRotationAssessmentService $assessments,
        private readonly PkpaApotekAssessmentService $rubrics
    ) {}

    public function index(Request $request): View
    {
        $id = $request->user()->core_user_id;
        $type = static::TYPE;
        $mine = fn ($q) => $q->where('assessor_type', $type.'_supervisor')->where('core_user_id', $id)->where('status', '!=', 'replaced');
        $runs = PkpaRotationRun::query()->whereNull('cancelled_at')->whereNotIn('status', ['cancelled', 'superseded'])
            ->where(fn ($q) => $q->forSupervisor($type, $id)
                ->when(filled($id), fn ($q) => $q->orWhereHas('rotationAssessment.assessors', $mine)))
            ->with(['practiceDomain', 'practiceDomainOption', 'practiceSite.practiceDomainOption', 'enrollment', 'academicReadinessReviews',
                'rotationAssessment.scheme', 'rotationAssessment.assessors' => fn ($q) => $mine($q)->with('scores.component'),
            ])->orderBy('scheduled_start_date')->get();

        $attendanceSummaries = [];
        foreach ($runs as $run) {
            $assessment = $run->rotationAssessment;
            $assessment?->setRelation('rotationRun', $run);
            foreach ($assessment?->assessors ?? [] as $assignment) {
                $assignment->setRelation('assessment', $assessment);
                foreach ($assignment->scores as $score) {
                    $score->setRelation('assessor', $assignment)->setRelation('assessment', $assessment);
                    if ($type === 'field' && PkpaPreceptorAssessment::keyFor($run) === 'APT') {
                        $attendanceSummaries[$score->id] = $this->rubrics->attendanceSummary($score);
                    }
                }
            }
        }

        return view($type.'-supervisor.pkpa-assessments.index', compact('runs', 'attendanceSummaries'));
    }

    public function save(Request $request, PkpaRotationComponentScore $score): RedirectResponse
    {
        return $this->record($request, $score, false);
    }

    public function submit(Request $request, PkpaRotationComponentScore $score): RedirectResponse
    {
        return $this->record($request, $score, true);
    }

    private function record(Request $request, PkpaRotationComponentScore $score, bool $submit): RedirectResponse
    {
        $actor = $request->user();
        DB::transaction(function () use ($request, $score, $actor, $submit) {
            $current = PkpaRotationComponentScore::lockForUpdate()->findOrFail($score->id);
            $assignment = $current->assessor;
            abort_unless($assignment?->assessor_type === static::TYPE.'_supervisor', 403);
            if (blank($actor->core_user_id) || (string) $assignment->core_user_id !== (string) $actor->core_user_id || $assignment->status === 'replaced') {
                throw ValidationException::withMessages(['authorization' => 'Penilaian ini tidak ditugaskan kepada Anda.']);
            }
            $run = $current->assessment->rotationRun;
            abort_if($run->cancelled_at || in_array($run->status, ['cancelled', 'superseded'], true), 403);
            $request->validate(['score_version' => ['sometimes', 'required', 'integer', 'min:0']]);
            if ($request->has('score_version') && $request->integer('score_version') !== (int) $current->row_version) {
                throw ValidationException::withMessages(['score' => 'Nilai sudah berubah. Muat ulang sebelum menyimpan.']);
            }

            if (PkpaPreceptorAssessment::supports($current)) {
                $data = $request->validate([
                    'criteria' => ['required', 'array'], 'criteria.*' => ['nullable', 'integer', 'between:1,5'],
                    'criterion_notes' => ['nullable', 'array'], 'criterion_notes.*' => ['nullable', 'string', 'max:1000'],
                    'overall_comments' => ['nullable', 'string'], 'strengths' => ['nullable', 'string'],
                    'improvements' => ['nullable', 'string'], 'development_suggestions' => ['nullable', 'string'],
                    'recommendations' => ['nullable', 'array'], 'recommendations.*' => ['nullable', 'in:yes,no'],
                ]);
                $saved = $this->rubrics->save($current, $data, $actor);
                if ($submit) {
                    $this->rubrics->submit($saved, $actor);
                }
            } else {
                $data = $request->validate(['raw_score' => ['required', 'numeric', 'min:0'], 'comments' => ['nullable', 'string']]);
                $saved = $this->assessments->saveDirectScore($current, (string) $data['raw_score'], $data['comments'] ?? null, $actor);
                if ($submit) {
                    $this->assessments->submitScore($saved, $actor);
                }
            }
            if ($submit && static::TYPE === 'field') {
                app(PkpaPreceptorLinkService::class)->closeForScore($saved);
            }
        });

        return redirect()->route(static::TYPE.'-supervisor.pkpa-assessments.index')
            ->with('status', $submit ? 'Nilai dikirim dan dikunci.' : 'Draf penilaian disimpan.');
    }
}
