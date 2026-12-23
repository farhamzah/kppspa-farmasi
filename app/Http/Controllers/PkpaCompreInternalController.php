<?php

namespace App\Http\Controllers;

use App\Models\PkpaCompreExternalScore;
use App\Services\PkpaCompreExternalService;
use App\Services\PkpaComprePortfolioReadiness;
use App\Support\PkpaComprePolicy;
use Illuminate\Http\Request;

class PkpaCompreInternalController extends Controller
{
    public function index(Request $request)
    {
        return view('internal-supervisor.pkpa-compre.index', [
            'scores' => PkpaCompreExternalScore::whereHas('compreSession', fn ($q) => $q->verified())->where('assessor_user_id', $request->user()->id)
                ->when($request->session()->get('active_role') !== 'pembimbing_dalam', fn ($q) => $q->where('panel_slot', '!=', 'chair'))
                ->with('compreSession')->get()->sortBy('compreSession.starts_at'),
        ]);
    }

    public function show(Request $request, PkpaCompreExternalScore $score, PkpaComprePortfolioReadiness $reports)
    {
        $this->authorizeScore($request, $score);
        $session = $score->compreSession;

        return view('internal-supervisor.pkpa-compre.score', [
            'portfolioPdfs' => $reports->examinerPdfs($session, $score->panel_slot),
            'portfolioRoute' => 'pkpa-compre.internal.portfolio',
            'score' => $score, 'examLabel' => 'Sidang Komprehensif Tahap '.$session->stage,
            'assessorName' => $score->assessor_name_snapshot,
            'assignmentLabel' => PkpaComprePolicy::coverage($session, $score->panel_slot),
            'schedule' => $session->starts_at->format('d/m/Y H:i').' - '.$session->ends_at->format('H:i').' WIB / '.$session->roomLabel(),
            'backUrl' => route('pkpa-compre.internal.index'), 'saveUrl' => route('pkpa-compre.internal.save', $score),
            'correctionReason' => $score->status === 'correction' ? $score->events()->where('action', 'reopened')->first()?->reason : null,
        ]);
    }

    public function portfolio(Request $request, PkpaCompreExternalScore $score, int $document, PkpaComprePortfolioReadiness $reports)
    {
        $this->authorizeScore($request, $score);
        $pdf = $reports->examinerPdfs($score->compreSession, $score->panel_slot)->firstWhere('id', $document);
        abort_unless($pdf, 404);

        return $pdf->pdfResponse();
    }

    public function save(Request $request, PkpaCompreExternalScore $score, PkpaCompreExternalService $service)
    {
        $this->authorizeScore($request, $score);
        $score = $service->saveInternal($score, $request->all(), $request->user());

        return redirect()->route('pkpa-compre.internal.show', $score)->with('status', $score->status === 'submitted' ? 'Nilai final telah dikunci.' : 'Draf penilaian tersimpan.');
    }

    private function authorizeScore(Request $request, PkpaCompreExternalScore $score): void
    {
        abort_unless((int) $score->assessor_user_id === (int) $request->user()->id
            && $score->compreSession()->verified()->exists(), 404);
        abort_if($score->panel_slot === 'chair' && $request->session()->get('active_role') !== 'pembimbing_dalam', 403);
    }
}
