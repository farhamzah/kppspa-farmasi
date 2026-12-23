<?php

namespace App\Http\Controllers;

use App\Models\PkpaPreceptorAssessmentLink;
use App\Services\PkpaApotekAssessmentService;
use App\Services\PkpaPreceptorLinkService;
use App\Support\PkpaPreceptorAssessment;
use Illuminate\Http\Request;

class PkpaPreceptorExternalController extends Controller
{
    private const ACCESS = 'pkpa_preceptor_access';

    public function open(Request $request, string $token)
    {
        $link = PkpaPreceptorAssessmentLink::where('access_digest', hash('sha256', $token))->first();
        abort_if(! $link || $link->revoked_at, 410, 'Tautan penilaian tidak tersedia.');
        $request->session()->regenerate();
        $request->session()->put(self::ACCESS, ['id' => $link->id, 'digest' => $link->access_digest]);

        return redirect()->route('external-preceptor.index');
    }

    public function index(Request $request)
    {
        $link = $this->link($request);
        $scores = $link->isOpen() ? $link->scores()->with(PkpaPreceptorLinkService::SCORE_RELATIONS)->get()
            ->filter(fn ($score) => $link->matches($score) && PkpaPreceptorAssessment::readyForLink($score))
            ->sortBy(fn ($score) => $score->assessment->rotationRun->studentDisplayName()) : collect();

        return view('external.pkpa-preceptor.index', ['link' => $link->load('site'), 'scores' => $scores]);
    }

    public function show(Request $request, int $score, PkpaApotekAssessmentService $rubrics)
    {
        $link = $this->link($request);
        $score = $link->scores()->with(PkpaPreceptorLinkService::SCORE_RELATIONS)->findOrFail($score);
        abort_unless($link->permits($score), 404);

        return view($request->boolean('panel') ? 'external.pkpa-preceptor.score-panel' : 'external.pkpa-preceptor.score', [
            'score' => $score,
            'run' => $score->assessment->rotationRun,
            'attendanceSummary' => $link->rubric_key === 'APT' ? $rubrics->attendanceSummary($score) : null,
        ]);
    }

    public function save(Request $request, int $score, PkpaPreceptorLinkService $links)
    {
        return $this->write($request, $score, $links, false);
    }

    public function submit(Request $request, int $score, PkpaPreceptorLinkService $links)
    {
        return $this->write($request, $score, $links, true);
    }

    public function leave(Request $request)
    {
        $request->session()->forget(self::ACCESS);

        return redirect()->route('landing');
    }

    private function write(Request $request, int $score, PkpaPreceptorLinkService $links, bool $submit)
    {
        $link = $this->link($request);
        $data = $request->validate([
            'score_version' => ['required', 'integer', 'min:0'],
            'criteria' => ['nullable', 'array', 'max:50'], 'criteria.*' => ['nullable', 'integer', 'between:1,5'],
            'overall_comments' => ['nullable', 'string', 'max:5000'],
            'strengths' => ['nullable', 'string', 'max:5000'], 'improvements' => ['nullable', 'string', 'max:5000'],
            'development_suggestions' => ['nullable', 'string', 'max:5000'],
            'recommendations' => ['nullable', 'array:competency_met,portfolio_accepted,final_exam_recommended'],
            'recommendations.*' => ['nullable', 'in:yes,no'],
        ]);
        $links->save($link, $score, $data, $submit);

        if ($request->expectsJson()) {
            return response()->json(['message' => $submit ? 'Nilai sudah dikirim dan dikunci.' : 'Draf tersimpan.', 'final' => $submit]);
        }

        return $submit
            ? redirect()->route('external-preceptor.index')->with('status', 'Nilai sudah dikirim dan dikunci.')
            : redirect()->route('external-preceptor.pkpa-assessments.scores.show', $score)->with('status', 'Draf tersimpan.');
    }

    private function link(Request $request): PkpaPreceptorAssessmentLink
    {
        $access = $request->session()->get(self::ACCESS, []);
        $link = PkpaPreceptorAssessmentLink::find($access['id'] ?? 0);
        abort_unless($link && ! $link->revoked_at && hash_equals($link->access_digest, (string) ($access['digest'] ?? '')), 410, 'Buka tautan penilaian terbaru dari koordinator.');

        return $link;
    }
}
