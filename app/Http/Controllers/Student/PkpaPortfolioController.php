<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\PkpaPortfolioExportVersion;
use App\Models\PkpaPortfolioTemplate;
use App\Models\PkpaRotationPortfolio;
use App\Models\PkpaRotationRun;
use App\Services\PkpaPortfolioBuilderService;
use App\Support\PkpaApotekPortfolio;
use App\Support\PkpaHealthOfficePortfolio;
use App\Support\PkpaHospitalPortfolio;
use App\Support\PkpaIndustryPortfolio;
use App\Support\PkpaLokaPomPortfolio;
use App\Support\PkpaPuskesmasPortfolio;
use App\Support\PkpaPuskesmasPortfolioRevision;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class PkpaPortfolioController extends Controller
{
    public function __construct(private readonly PkpaPortfolioBuilderService $portfolios) {}

    public function index(Request $request)
    {
        $runs = PkpaRotationRun::with(['program', 'practiceDomain', 'practiceDomainOption', 'practiceSite', 'currentPortfolio.latestSignedDocument'])
            ->forStudent($request->user()->core_user_id)
            ->whereNull('cancelled_at')->whereNotIn('status', ['cancelled', 'superseded'])
            ->latest()
            ->get();
        $supportedRuns = $runs->filter(function (PkpaRotationRun $run) {
            if (PkpaRotationPortfolio::usesUploadReview() && $run->currentPortfolio) {
                return true;
            }
            return (PkpaApotekPortfolio::isApotekCode($run->practiceDomain?->code)
                || PkpaHospitalPortfolio::isHospitalCode($run->practiceDomain?->code)
                || PkpaIndustryPortfolio::isIndustryCode($run->practiceDomain?->code)
                || $run->practiceDomainOption?->code === 'PUSKESMAS'
                || $run->practiceDomainOption?->code === 'DINKES'
                || $run->practiceDomainOption?->code === 'LOKAPOM'
                || $run->practiceDomain?->code === 'PBF')
                && PkpaPortfolioTemplate::query()
                    ->where('practice_domain_id', $run->practice_domain_id)
                    ->where('is_current', true)
                    ->where('status', 'active')
                    ->when($run->practiceDomainOption?->code === 'PUSKESMAS', fn ($query) => $query->whereIn('code', [PkpaPuskesmasPortfolio::TEMPLATE_CODE, PkpaPuskesmasPortfolioRevision::TEMPLATE_CODE]))
                    ->when($run->practiceDomainOption?->code === 'DINKES', fn ($query) => $query->where('code', PkpaHealthOfficePortfolio::TEMPLATE_CODE))
                    ->when($run->practiceDomainOption?->code === 'LOKAPOM', fn ($query) => $query->where('code', PkpaLokaPomPortfolio::TEMPLATE_CODE))
                    ->where(function ($query) use ($run) {
                        $query->whereNull('pkpa_program_id')->orWhere('pkpa_program_id', $run->pkpa_program_id);
                    })
                    ->exists();
        });
        if (PkpaRotationPortfolio::usesUploadReview()) {
            $portfolios = $supportedRuns->sortBy('scheduled_start_date')->map(fn ($run) =>
                ($run->currentPortfolio ?? $this->portfolios->ensureForRun($run, $request->user()))->setRelation('rotationRun', $run));
            if ($request->filled('run') && ($selected = $portfolios->firstWhere('pkpa_rotation_run_id', $request->integer('run')))) {
                return redirect()->route('student.pkpa-portfolios.show', $selected);
            }

            return view('student.pkpa-portfolios.uploads', compact('portfolios'));
        }
        $items = $supportedRuns->map(fn ($run) => $this->portfolios->ensureForRun($run, $request->user())->setRelation('rotationRun', $run));

        return view('student.pkpa-portfolios.index', [
            'portfolios' => $items,
            'supported_runs' => $supportedRuns->count(),
            'hidden_runs' => max(0, $runs->count() - $supportedRuns->count()),
        ]);
    }

    public function show(Request $request, PkpaRotationPortfolio $portfolio)
    {
        abort_unless($this->portfolios->canAccess($portfolio, $request->user()), 403);
        if (PkpaRotationPortfolio::usesUploadReview() && ! $request->boolean('editor') && ! $request->filled('report')) {
            return view('student.pkpa-portfolios.upload', ['portfolio' => $portfolio->load('reviews', 'latestSignedDocument')]);
        }

        $portfolio = $this->portfolios->syncProgress($portfolio->fresh(['template.sections', 'sectionRecords', 'caseReports', 'weeklyReflections', 'selfAssessments', 'documentationItems', 'reviews', 'exportVersions']));

        return view('student.pkpa-portfolios.show', compact('portfolio'));
    }

    public function showIntegrity(Request $request, PkpaRotationPortfolio $portfolio)
    {
        abort_unless($this->portfolios->canAccess($portfolio, $request->user()), 403);
        $portfolio = $this->portfolios->syncProgress($portfolio->fresh(['rotationRun.practiceSite', 'rotationRun.enrollment']));
        $sheet = $this->portfolios->integritySheetData($portfolio);

        return view('student.pkpa-portfolios.integrity-sheet', [
            'portfolio' => $portfolio,
            'sheet' => $sheet,
            'interactive' => true,
        ]);
    }

    public function acknowledge(Request $request, PkpaRotationPortfolio $portfolio)
    {
        $this->portfolios->acknowledgeIntegrity($portfolio, $request->user());

        return back()->with('status', 'Pakta integritas disetujui.');
    }

    public function declineIntegrity(Request $request, PkpaRotationPortfolio $portfolio)
    {
        abort_unless($this->portfolios->canAccess($portfolio, $request->user()), 403);

        return redirect()
            ->route('student.pkpa-portfolios.show', $portfolio)
            ->withErrors(['integrity' => 'Pakta integritas belum disetujui. Silakan baca kembali sebelum melanjutkan pengiriman portofolio.']);
    }

    public function verifyIntegrity(Request $request, PkpaRotationPortfolio $portfolio)
    {
        abort_unless($request->hasValidSignature() && $this->portfolios->matchesIntegrityToken($portfolio, $request->query('token')), 403);
        $sheet = $this->portfolios->integritySheetData($portfolio);

        return view('student.pkpa-portfolios.integrity-sheet', [
            'portfolio' => $portfolio,
            'sheet' => $sheet,
            'interactive' => false,
        ]);
    }

    public function storeSection(Request $request, PkpaRotationPortfolio $portfolio, string $sectionCode)
    {
        abort_unless($this->portfolios->canAccess($portfolio, $request->user()), 403);
        $portfolio->loadMissing('template.sections');
        $section = $portfolio->template?->sections->firstWhere('code', $sectionCode);
        abort_unless($section && in_array($section->source_type, ['structured_form', 'attachment_list'], true), 404);
        if ($portfolio->template?->code === PkpaPuskesmasPortfolioRevision::TEMPLATE_CODE) {
            $request->validate(['_pkm_complete' => ['required', Rule::in(['1'])]], ['_pkm_complete.required' => 'Isian tidak terkirim lengkap. Kurangi jumlah entri atau hubungi pengelola; data tersimpan tidak diubah.']);
        }

        $rules = [];
        foreach (data_get($section->content_schema, 'fields', []) as $field) {
            if (($field['type'] ?? null) === 'multiselect') {
                $rules[$field['name']] = ['nullable', 'array'];
                $rules[$field['name'].'.*'] = ['string', Rule::in($field['options'] ?? [])];

                continue;
            }

            $rules[$field['name']] = ['nullable', 'string'];
        }

        $data = $portfolio->template?->code === PkpaPuskesmasPortfolioRevision::TEMPLATE_CODE && isset(PkpaPuskesmasPortfolioRevision::sections()[$sectionCode])
            ? PkpaPuskesmasPortfolioRevision::clean($sectionCode, $request->all()) : $request->validate($rules);
        $this->portfolios->saveSectionRecord($portfolio, $sectionCode, $data, $request->user());

        return back()->with('status', $section->title.' tersimpan.');
    }

    public function storeReportActivity(Request $request, PkpaRotationPortfolio $portfolio, string $sectionCode)
    {
        $definition = $this->reportDefinition($sectionCode);
        $this->portfolios->saveReportActivity($portfolio, $sectionCode, $request->validate($this->reportActivityRules($definition)), $request->user());

        return redirect()->route('student.pkpa-portfolios.show', ['portfolio' => $portfolio, 'report' => $sectionCode])->withFragment('laporan-'.$sectionCode)->with('status', 'Kegiatan tersimpan.');
    }

    public function updateReportActivity(Request $request, PkpaRotationPortfolio $portfolio, string $sectionCode, string $entryId)
    {
        $definition = $this->reportDefinition($sectionCode);
        $this->portfolios->saveReportActivity($portfolio, $sectionCode, $request->validate($this->reportActivityRules($definition)), $request->user(), $entryId);

        return redirect()->route('student.pkpa-portfolios.show', ['portfolio' => $portfolio, 'report' => $sectionCode])->withFragment('laporan-'.$sectionCode)->with('status', 'Kegiatan diperbarui.');
    }

    public function destroyReportActivity(Request $request, PkpaRotationPortfolio $portfolio, string $sectionCode, string $entryId)
    {
        $this->reportDefinition($sectionCode);
        $this->portfolios->deleteReportActivity($portfolio, $sectionCode, $entryId, $request->user());

        return redirect()->route('student.pkpa-portfolios.show', ['portfolio' => $portfolio, 'report' => $sectionCode])->withFragment('laporan-'.$sectionCode)->with('status', 'Kegiatan dihapus.');
    }

    private function reportDefinition(string $sectionCode): array
    {
        $definition = PkpaApotekPortfolio::sectionDefinition($sectionCode);
        abort_unless($definition && in_array($sectionCode, PkpaApotekPortfolio::reportSectionCodes(), true), 404);

        return $definition;
    }

    private function reportActivityRules(array $definition): array
    {
        $rules = [
            'purpose' => ['required', 'string'],
            'description' => ['required', 'string'],
            'result' => ['required', 'string'],
        ];
        $rules['activity'] = ['required', 'string', 'max:255'];

        return $rules;
    }

    public function storeCase(Request $request, PkpaRotationPortfolio $portfolio)
    {
        $data = $request->validate([
            'case_code' => ['required', 'string', 'max:255'],
            'case_date' => ['nullable', 'date'],
            'patient_initials' => ['nullable', 'string', 'max:16'],
            'gender' => ['nullable', 'string', 'max:32'],
            'age' => ['nullable', 'integer', 'min:0', 'max:130'],
            'weight_kg' => ['nullable', 'numeric', 'min:0', 'max:999.99'],
            'height_cm' => ['nullable', 'numeric', 'min:0', 'max:999.99'],
            'complaint' => ['nullable', 'string'],
            'diagnosis' => ['nullable', 'string'],
            'history' => ['nullable', 'string'],
            'past_medical_history' => ['nullable', 'string'],
            'family_history' => ['nullable', 'string'],
            'allergy' => ['nullable', 'string'],
            'medication_use' => ['nullable', 'string'],
            'drug_data' => ['nullable', 'array', 'max:30'],
            'drug_data.*.name' => ['nullable', 'string', 'max:255'],
            'drug_data.*.dose' => ['nullable', 'string', 'max:100'],
            'drug_data.*.frequency' => ['nullable', 'string', 'max:100'],
            'drug_data.*.route' => ['nullable', 'string', 'max:100'],
            'drug_data.*.indication' => ['nullable', 'string', 'max:255'],
            'soap' => ['nullable', 'array'],
            'soap.subjective' => ['nullable', 'string'],
            'soap.objective' => ['nullable', 'string'],
            'soap.assessment' => ['nullable', 'string'],
            'soap.plan' => ['nullable', 'string'],
            'drp' => ['nullable', 'string'],
            'drp_items' => ['nullable', 'array'],
            'drp_items.*.type' => ['nullable', 'string', 'max:255'],
            'drp_items.*.status' => ['nullable', 'in:ada,tidak'],
            'drp_items.*.note' => ['nullable', 'string'],
            'intervention' => ['nullable', 'string'],
            'monitoring' => ['nullable', 'string'],
            'evaluation' => ['nullable', 'string'],
            'education' => ['nullable', 'string'],
            'conclusion' => ['nullable', 'string'],
            'references' => ['nullable', 'string'],
            'anonymization_confirmed' => ['accepted'],
        ]);
        $this->portfolios->saveCase($portfolio, $data, $request->user());

        return back()->with('status', 'Studi kasus tersimpan.');
    }

    public function storeReflection(Request $request, PkpaRotationPortfolio $portfolio)
    {
        $data = $request->validate([
            'week_number' => ['required', 'integer', 'min:1'],
            'period_start_date' => ['nullable', 'date'],
            'period_end_date' => ['nullable', 'date'],
            'unit' => ['nullable', 'string', 'max:255'],
            'target' => ['nullable', 'string'],
            'achievement' => ['nullable', 'string'],
            'obstacle' => ['nullable', 'string'],
            'solution' => ['nullable', 'string'],
            'reflection' => ['nullable', 'string'],
            'next_plan' => ['nullable', 'string'],
        ]);
        $this->portfolios->saveReflection($portfolio, $data, $request->user());

        return back()->with('status', 'Refleksi tersimpan.');
    }

    public function storeSelfAssessment(Request $request, PkpaRotationPortfolio $portfolio)
    {
        $data = $request->validate([
            'aspect' => ['required', 'string', 'max:255'],
            'score' => ['required', 'integer', 'min:1', 'max:5'],
            'evidence_experience' => ['nullable', 'string'],
            'strength' => ['nullable', 'string'],
            'weakness' => ['nullable', 'string'],
            'improvement_plan' => ['nullable', 'string'],
            'final_reflection' => ['nullable', 'string'],
        ]);
        $this->portfolios->saveSelfAssessment($portfolio, $data, $request->user());

        return back()->with('status', 'Penilaian Diri tersimpan.');
    }

    public function storeDocumentation(Request $request, PkpaRotationPortfolio $portfolio)
    {
        $data = $request->validate([
            'category' => ['nullable', 'string', 'max:255'],
            'activity_date' => ['nullable', 'date'],
            'activity' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'competency_label' => ['nullable', 'string', 'max:255'],
            'anonymization_confirmed' => ['accepted'],
            'consent_confirmed' => ['accepted'],
            'file' => ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,pdf'],
        ]);
        unset($data['file']);
        $this->portfolios->saveDocumentation($portfolio, $data, $request->file('file'), $request->user());

        return back()->with('status', 'Dokumentasi tersimpan.');
    }

    public function submit(Request $request, PkpaRotationPortfolio $portfolio)
    {
        $this->portfolios->submit($portfolio, $request->user());

        return back()->with('status', config('my_pkpa.preceptor_document_validation_enabled') ? 'Portofolio dikirim ke Preseptor.' : 'Portofolio dikirim ke Pembimbing Dalam.');
    }

    public function submitToInternal(Request $request, PkpaRotationPortfolio $portfolio)
    {
        $this->portfolios->submitToInternal($portfolio, $request->user());

        return back()->with('status', 'Portofolio dikirim ke Pembimbing Dalam.');
    }

    public function export(Request $request, PkpaRotationPortfolio $portfolio, string $format)
    {
        $version = $this->portfolios->export($portfolio, $format, $request->user());

        return redirect()->route('student.pkpa-portfolios.exports.download', $version);
    }

    public function download(Request $request, PkpaPortfolioExportVersion $version)
    {
        abort_unless($this->portfolios->canAccess($version->portfolio, $request->user()), 403);

        return Storage::disk($version->disk)->download($version->path, $version->original_filename, [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
