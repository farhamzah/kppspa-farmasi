<?php

namespace App\Http\Controllers;

use App\Models\PkpaCompreExaminerLink;
use App\Services\PkpaCompreExternalService;
use App\Services\PkpaComprePortfolioReadiness;
use App\Support\PkpaComprePolicy;
use Illuminate\Http\Request;

class PkpaCompreExternalController extends Controller
{
    public function open(Request $request, string $token, PkpaCompreExternalService $service)
    {
        $link = $service->resolve($token);
        $request->session()->regenerate();
        $request->session()->put('pkpa_compre_access', ['id' => $link->id, 'hash' => $link->token_hash]);

        return redirect()->route('pkpa-compre.external.index');
    }

    public function index(Request $request)
    {
        $link = $this->link($request);

        return view('external.pkpa-compre.index', ['link' => $link->load([
            'scores' => fn ($q) => $q->whereHas('linkedSession', fn ($q) => $q->verified())->with('linkedSession'),
        ])]);
    }

    public function show(Request $request, int $score, PkpaComprePortfolioReadiness $reports)
    {
        $link = $this->link($request);

        $score = $link->scores()->whereHas('linkedSession', fn ($q) => $q->verified())->with('linkedSession')->findOrFail($score);
        $session = $score->linkedSession;

        return view('external.pkpa-compre.score', ['link' => $link, 'score' => $score,
            'portfolioPdfs' => $reports->examinerPdfs($session, $session->external_domain),
            'portfolioRoute' => 'pkpa-compre.external.portfolio',
            'examLabel' => $link->exam_label, 'assessorName' => $link->examiner_name,
            'assignmentLabel' => PkpaComprePolicy::coverage($session, $session->external_domain),
            'schedule' => $session->starts_at->format('d/m/Y H:i').' - '.$session->ends_at->format('H:i').' WIB / '.$session->roomLabel(),
            'backUrl' => route('pkpa-compre.external.index'), 'saveUrl' => route('pkpa-compre.external.save', $score),
            'correctionReason' => $score->status === 'correction' ? $score->events()->where('action', 'reopened')->first()?->reason : null]);
    }

    public function portfolio(Request $request, int $score, int $document, PkpaComprePortfolioReadiness $reports)
    {
        $assigned = $this->link($request)->scores()->findOrFail($score);
        $session = $assigned->linkedSession()->verified()->firstOrFail();
        $pdf = $reports->examinerPdfs($session, $session->external_domain)->firstWhere('id', $document);
        abort_unless($pdf, 404);

        return $pdf->pdfResponse();
    }

    public function save(Request $request, int $score, PkpaCompreExternalService $service)
    {
        $link = $this->link($request);
        $service->save($link, $score, $request->all(), (string) $request->session()->get('pkpa_compre_access.hash'));

        return redirect()->route('pkpa-compre.external.score', $score)->with('status', $request->input('action') === 'submit' ? 'Nilai final telah dikirim dan dikunci.' : 'Draf penilaian tersimpan.');
    }

    public function close(Request $request)
    {
        $request->session()->forget('pkpa_compre_access');

        return redirect('/');
    }

    private function link(Request $request): PkpaCompreExaminerLink
    {
        $access = $request->session()->get('pkpa_compre_access', []);
        $link = PkpaCompreExaminerLink::find($access['id'] ?? 0);
        abort_unless($link && $link->isAvailable() && hash_equals($link->token_hash, (string) ($access['hash'] ?? '')), 410, 'Akses penilaian tidak tersedia. Buka tautan terbaru dari koordinator.');

        return $link;
    }
}
