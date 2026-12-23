<?php

namespace App\Http\Controllers\InternalSupervisor;

use App\Http\Controllers\Controller;
use App\Models\PkpaRotationPortfolio;
use App\Models\PkpaRotationRun;
use App\Services\PkpaPortfolioBuilderService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PkpaPortfolioReviewController extends Controller
{
    public function __construct(private readonly PkpaPortfolioBuilderService $portfolios) {}

    public function index(Request $request)
    {
        if (PkpaRotationPortfolio::usesUploadReview()) {
            return $this->uploads($request);
        }

        $runs = PkpaRotationRun::query()
            ->forSupervisor('internal', $request->user()->core_user_id)
            ->whereNull('cancelled_at')
            ->when($request->filled('domain'), fn ($q) => $q->where('practice_domain_id', $request->integer('domain')))
            ->with(['practiceDomain', 'practiceDomainOption', 'practiceSite.practiceDomainOption', 'enrollment', 'currentPortfolio.practiceDomain'])
            ->latest('scheduled_start_date')
            ->get();

        if ($request->filled('q')) {
            $search = mb_strtolower(trim($request->string('q')->toString()));
            $runs = $runs->filter(fn ($run) => str_contains(mb_strtolower($run->studentDisplayName().' '.$run->studentDisplaySecondary().' '.$run->practiceSite?->name), $search));
        }
        $status = $request->query('status', config('my_pkpa.preceptor_document_validation_enabled') ? 'all' : 'ready');
        if ($status === 'ready') {
            $runs = $runs->filter(fn ($run) => in_array($run->currentPortfolio?->status, PkpaRotationPortfolio::internalReviewStatuses(), true));
        }

        $pagination = new LengthAwarePaginator(
            $runs->values()->forPage(max(1, $request->integer('page', 1)), 50)->values(),
            $runs->count(), 50, max(1, $request->integer('page', 1)),
            ['path' => $request->url(), 'query' => $request->query()]
        );
        $runs = $pagination->getCollection();

        return view('internal-supervisor.pkpa-portfolios.index', compact('runs', 'pagination', 'status'));
    }

    private function uploads(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'venue' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:all,ready,revision,approved'],
        ]);
        $status = $filters['status'] ?? 'ready';
        $search = mb_strtolower(trim($filters['q'] ?? ''));
        $runs = PkpaRotationRun::query()
            ->forSupervisor('internal', $request->user()->core_user_id)
            ->whereNull('cancelled_at')->whereNotIn('status', ['cancelled', 'superseded'])
            ->whereHas('currentPortfolio.latestSignedDocument')
            ->with(['practiceDomain', 'practiceDomainOption', 'practiceSite.practiceDomainOption', 'enrollment', 'currentPortfolio.latestSignedDocument'])
            ->orderBy('scheduled_start_date')->orderBy('id')->get();

        $states = [];
        foreach ($runs as $run) {
            $portfolio = $run->currentPortfolio;
            $portfolio->setRelation('rotationRun', $run);
            $states[$run->id] = $portfolio->uploadReviewState();
        }
        $runs = $runs->filter(fn ($run) => $states[$run->id] !== null);
        $venues = $runs->map(fn ($run) => $run->assessmentVenue())->unique();
        $runs = $runs->filter(fn ($run) => (empty($filters['venue']) || $run->assessmentVenue() === $filters['venue'])
            && ($search === '' || str_contains(mb_strtolower($run->studentDisplayName().' '.$run->studentDisplaySecondary().' '.$run->practiceSite?->name), $search)));
        $counts = $runs->countBy(fn ($run) => $states[$run->id])->all();
        $counts['all'] = $runs->count();
        if ($status !== 'all') {
            $runs = $runs->filter(fn ($run) => $states[$run->id] === $status);
        }
        $page = max(1, $request->integer('page', 1));
        $pagination = new LengthAwarePaginator($runs->values()->forPage($page, 50)->values(), $runs->count(), 50, $page,
            ['path' => $request->url(), 'query' => $request->query()]);

        return view('internal-supervisor.pkpa-portfolios.uploads', compact('pagination', 'states', 'counts', 'status', 'venues', 'filters'));
    }

    public function show(Request $request, PkpaRotationPortfolio $portfolio)
    {
        if (PkpaRotationPortfolio::usesUploadReview()) {
            $run = PkpaRotationRun::forSupervisor('internal', $request->user()->core_user_id)
                ->whereNull('cancelled_at')->whereNotIn('status', ['cancelled', 'superseded'])
                ->find($portfolio->pkpa_rotation_run_id);
            abort_unless($run, 403);
            $portfolio->setRelation('rotationRun', $run);
            $state = $portfolio->uploadReviewState();
            abort_unless($state, 404);

            return view('internal-supervisor.pkpa-portfolios.pdf', compact('portfolio', 'state', 'run'));
        }

        abort_unless($this->portfolios->canAccess($portfolio, $request->user()), 403);

        $portfolio = $this->portfolios->syncProgress($portfolio->fresh());

        return view('internal-supervisor.pkpa-portfolios.show', ['portfolio' => $portfolio->load(['sectionRecords.templateSection', 'weeklyReflections', 'selfAssessments', 'reviews'])]);
    }

    public function approve(Request $request, PkpaRotationPortfolio $portfolio)
    {
        $request->validate(['comments' => ['nullable', 'string', 'max:1000'], 'document_id' => ['nullable', 'integer']]);
        $this->portfolios->review($portfolio, 'internal', 'approve', $request->string('comments')->toString(), $request->user(), $request->integer('document_id'));

        return back()->with('status', 'Portofolio disetujui Pembimbing Dalam.');
    }

    public function revision(Request $request, PkpaRotationPortfolio $portfolio)
    {
        $data = $request->validate(['comments' => ['required', 'string', 'max:1000'], 'document_id' => ['nullable', 'integer']]);
        $this->portfolios->review($portfolio, 'internal', 'revision_requested', $data['comments'], $request->user(), $request->integer('document_id'));

        return back()->with('status', 'Permintaan revisi portofolio dikirim ke mahasiswa.');
    }

    public function bulkApprove(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['required', 'integer', 'distinct'],
            'documents' => ['sometimes', 'array', 'max:100'],
            'documents.*' => ['integer'],
            'comments' => ['nullable', 'string', 'max:1000'],
        ]);
        DB::transaction(function () use ($request, $data) {
            $portfolios = PkpaRotationPortfolio::whereIn('id', $data['ids'])->orderBy('id')->lockForUpdate()->get();
            if ($portfolios->count() !== count($data['ids'])) {
                throw ValidationException::withMessages(['ids' => 'Sebagian portofolio tidak tersedia. Muat ulang antrean.']);
            }
            foreach ($portfolios as $portfolio) {
                $this->portfolios->review($portfolio, 'internal', 'approve', $data['comments'] ?? '', $request->user(), (int) ($data['documents'][$portfolio->id] ?? 0));
            }
        });

        return back()->with('status', count($data['ids']).' portofolio berhasil disetujui.');
    }
}
