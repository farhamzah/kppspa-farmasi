<?php

namespace App\Http\Controllers;

use App\Models\PkpaPortfolioSignedDocument;
use App\Models\PkpaRotationPortfolio;
use App\Services\PkpaPortfolioBuilderService;
use App\Services\PkpaPortfolioSignedDocumentService;
use Illuminate\Http\Request;

class PkpaPortfolioSignedDocumentController extends Controller
{
    public function store(Request $request, PkpaRotationPortfolio $portfolio, PkpaPortfolioSignedDocumentService $documents)
    {
        $data = $request->validate([
            'signed_file' => ['required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:20480'],
            'signatures_confirmed' => ['required', 'accepted'],
        ]);
        $document = $documents->store($portfolio, $data['signed_file'], $request->user());

        if (PkpaRotationPortfolio::usesUploadReview()) {
            return redirect()->route('student.pkpa-portfolios.show', $portfolio)
                ->with('status', "PDF versi {$document->version_number} terkirim ke Pembimbing Dalam.");
        }

        return back()->with('status', 'PDF bertanda tangan tersimpan sebagai '.$document->download_filename);
    }

    public function show(Request $request, PkpaPortfolioSignedDocument $document, PkpaPortfolioBuilderService $portfolios)
    {
        abort_unless($document->portfolio && $portfolios->canAccess($document->portfolio, $request->user()), 403);

        return $document->pdfResponse($request->boolean('download'));
    }
}
