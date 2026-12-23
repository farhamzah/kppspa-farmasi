<?php

namespace App\Http\Controllers\Management;

use App\Exports\PkpaPortfolioUploadExport;
use App\Http\Controllers\Controller;
use App\Models\PkpaEnrollment;
use App\Models\PkpaPortfolioExportVersion;
use App\Models\PkpaPortfolioTemplate;
use App\Models\PkpaProgram;
use App\Models\PkpaRotationPortfolio;
use App\Models\PkpaRotationRun;
use App\Services\PkpaPortfolioBuilderService;
use App\Services\PkpaPortfolioUploadReport;
use App\Support\SimplePdfReport;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

class PkpaPortfolioBuilderController extends Controller
{
    public function __construct(private readonly PkpaPortfolioBuilderService $portfolios) {}

    public function index(Request $request, PkpaPortfolioUploadReport $report)
    {
        $filters = $this->filters($request);
        $programs = PkpaProgram::query()->orderByDesc('is_active')->latest('id')->get(['id', 'code', 'name']);
        $program = isset($filters['program_id']) ? $programs->firstWhere('id', $filters['program_id']) : $programs->first();
        $view = $filters['view'] ?? 'report';
        if ($view === 'wahana' && empty($filters['wahana'])) {
            $filters['wahana'] = array_key_first(PkpaPortfolioUploadReport::WAHANA);
        }
        $rows = $view === 'templates' ? collect() : $report->rows($program, $filters);
        $page = min(LengthAwarePaginator::resolveCurrentPage(), max(1, (int) ceil($rows->count() / 25)));
        $pageRows = new LengthAwarePaginator($rows->forPage($page, 25), $rows->count(), 25, $page, ['path' => $request->url()]);

        return view('management.pkpa-portfolios.index', [
            'templates' => $view === 'templates' ? PkpaPortfolioTemplate::with(['practiceDomain'])->withCount('sections')->orderBy('code')->get() : collect(),
            'view' => $view, 'programs' => $programs, 'program' => $program, 'filters' => $filters,
            'rows' => $pageRows->appends($filters), 'wahana' => PkpaPortfolioUploadReport::WAHANA,
            'governmentPlacements' => PkpaPortfolioUploadReport::GOVERNMENT_PLACEMENTS,
            'totals' => collect(PkpaPortfolioUploadReport::WAHANA)->map(fn ($label, $code) => $rows->filter(fn ($row) => isset($row['documents'][$code]))->count()),
        ]);
    }

    public function uploadReport(Request $request, PkpaPortfolioUploadReport $report)
    {
        $data = $this->reportData($request, $report);

        return Excel::download(new PkpaPortfolioUploadExport($data['rows'], $data['headings'], $data['summary']['Program']), 'rekap-unggahan-portofolio.xlsx');
    }

    public function previewUploadReport(Request $request, PkpaPortfolioUploadReport $report)
    {
        return response()->view('management.pkpa-portfolios.report-preview', $this->reportData($request, $report) + [
            'printMode' => $request->boolean('print'),
        ], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function downloadUploadReportPdf(Request $request, PkpaPortfolioUploadReport $report)
    {
        $data = $this->reportData($request, $report);
        $meta = array_map(fn (string $value) => Str::limit($value, 52, '...'), $data['summary']);
        $meta['Status sel'] = 'Terunggah = PDF tersedia. Kosong = belum ada PDF.';

        return response(SimplePdfReport::table($data['title'], $meta, $data['headings'], $data['rows'], keepEmptyCells: true), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="rekap-unggahan-portofolio.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function reportData(Request $request, PkpaPortfolioUploadReport $report): array
    {
        $filters = $this->filters($request);
        $program = PkpaProgram::findOrFail($filters['program_id'] ?? null);
        $columns = PkpaPortfolioUploadReport::columns($filters);
        $wahana = PkpaPortfolioUploadReport::WAHANA[$filters['wahana'] ?? ''] ?? null;
        $status = $wahana ? ($filters['upload'] ?? null) : null;

        return [
            'title' => PkpaPortfolioUploadReport::TITLE,
            'headings' => PkpaPortfolioUploadReport::headings($columns),
            'rows' => PkpaPortfolioUploadReport::tableRows($report->rows($program, $filters), $columns),
            'filters' => $filters,
            'summary' => [
                'Program' => $program->code,
                'Wahana' => $wahana ?? 'Semua wahana',
                ...(isset($filters['penempatan']) ? ['Penempatan' => PkpaPortfolioUploadReport::GOVERNMENT_PLACEMENTS[$filters['penempatan']]] : []),
                'Status unggahan' => ['uploaded' => 'Sudah unggah', 'missing' => 'Belum unggah'][$status] ?? 'Semua status',
                'Pencarian' => $filters['q'] ?? '-',
            ],
        ];
    }

    public function student(PkpaEnrollment $enrollment, PkpaPortfolioUploadReport $report)
    {
        $program = PkpaProgram::findOrFail($enrollment->pkpa_program_id);
        $portfolios = $report->portfolios($program)->where('pkpa_enrollment_id', $enrollment->id)->with('signedDocuments')->get();

        return view('management.pkpa-portfolios.student', [
            'enrollment' => $enrollment,
            'portfolios' => $portfolios->groupBy(fn ($portfolio) => PkpaPortfolioUploadReport::mainVenue($report->placementCode($portfolio)) ?? 'other'),
            'placementLabels' => $portfolios->mapWithKeys(fn ($portfolio) => [
                $portfolio->id => PkpaPortfolioUploadReport::GOVERNMENT_PLACEMENTS[$report->placementCode($portfolio)] ?? null,
            ]),
            'availableScans' => $portfolios->mapWithKeys(function ($portfolio) use ($report) {
                $document = $portfolio->signedDocuments->sortByDesc('version_number')->first();

                return [$portfolio->id => $report->isAvailable($document) ? $document : null];
            }),
            'wahana' => PkpaPortfolioUploadReport::WAHANA,
        ]);
    }

    private function filters(Request $request): array
    {
        $filters = $request->validate([
            'program_id' => ['nullable', 'integer', Rule::exists('pkpa_programs', 'id')->whereNull('deleted_at')],
            'q' => ['nullable', 'string', 'max:120'],
            'wahana' => ['nullable', Rule::in([...array_keys(PkpaPortfolioUploadReport::WAHANA), 'PUSKESMAS'])],
            'penempatan' => ['nullable', Rule::in(array_keys(PkpaPortfolioUploadReport::GOVERNMENT_PLACEMENTS))],
            'upload' => ['nullable', Rule::in(['uploaded', 'missing'])],
            'view' => ['nullable', Rule::in(['wahana', 'templates'])],
        ]);

        if (($filters['wahana'] ?? null) === 'PUSKESMAS') {
            $filters['wahana'] = 'PEM';
            $filters['penempatan'] = 'PUSKESMAS';
        } elseif (($filters['wahana'] ?? null) !== 'PEM') {
            unset($filters['penempatan']);
        }

        return $filters;
    }

    public function ensure(Request $request, PkpaRotationRun $run)
    {
        $portfolio = $this->portfolios->ensureForRun($run, $request->user());

        return redirect()->route('management.pkpa-portfolios.index')->with('status', 'Portofolio dibuat/diperbarui: #'.$portfolio->id);
    }

    public function reopen(Request $request, PkpaRotationPortfolio $portfolio)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $this->portfolios->reopen($portfolio, $data['reason'], $request->user());

        return back()->with('status', 'Portofolio dibuka ulang.');
    }

    public function publish(Request $request, PkpaRotationPortfolio $portfolio)
    {
        $this->portfolios->publish($portfolio, $request->user());

        return back()->with('status', 'Portofolio diterbitkan dan dikunci.');
    }

    public function export(Request $request, PkpaRotationPortfolio $portfolio, string $format)
    {
        $version = $this->portfolios->export($portfolio, $format, $request->user());

        return redirect()->route('management.pkpa-portfolios.exports.download', $version);
    }

    public function download(Request $request, PkpaPortfolioExportVersion $version)
    {
        abort_unless($this->portfolios->canAccess($version->portfolio, $request->user()), 403);

        return Storage::disk($version->disk)->download($version->path, $version->original_filename, [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
