<?php

namespace App\Http\Controllers\InternalSupervisor;

use App\Http\Controllers\Controller;
use App\Models\PkpaAttendanceCorrectionRequest;
use App\Models\PkpaAttendanceRecord;
use App\Models\PkpaLogbookAttachment;
use App\Models\PkpaLogbookEntry;
use App\Models\PkpaRotationRun;
use App\Services\PkpaAttendanceService;
use App\Services\PkpaLogbookService;
use App\Support\PkpaDailyActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PkpaRotationOperationController extends Controller
{
    public function __construct(private readonly PkpaLogbookService $logbooks) {}

    public function index(Request $request): View
    {
        return $this->workspace($request);
    }

    public function show(Request $request, PkpaRotationRun $run): View
    {
        if (! $request->integer('logbook')) {
            return $this->workspace($request, $run);
        }

        abort_unless(PkpaRotationRun::forSupervisor('internal', $request->user()->core_user_id)
            ->whereKey($run->id)->whereNull('cancelled_at')->exists(), 403);
        $run->load(['practiceDomain', 'practiceSite', 'enrollment']);
        $selectedLogbook = $run->logbookEntries()->with(['attachments', 'reviews'])
            ->where('status', '!=', 'draft')->findOrFail($request->integer('logbook'));
        $nextReadyLogbook = $run->logbookEntries()->whereKeyNot($selectedLogbook->id)
            ->whereIn('status', PkpaLogbookEntry::internalReviewStatuses())->oldest('entry_date')->first();
        $date = $selectedLogbook->entry_date->toDateString();
        $record = $run->attendanceRecords()->whereDate('attendance_date', $date)
            ->where('submission_status', '!=', 'draft')->first();
        $day = new PkpaDailyActivity($run, $date, $record, $selectedLogbook);

        return view('internal-supervisor.pkpa-operations.show', compact('run', 'selectedLogbook', 'nextReadyLogbook', 'day'));
    }

    private function workspace(Request $request, ?PkpaRotationRun $selectedRun = null): View
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'domain' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => array_merge(['nullable', 'date_format:Y-m-d'], $request->filled('date_from') ? ['after_or_equal:date_from'] : []),
        ]);
        $runs = PkpaRotationRun::forSupervisor('internal', $request->user()->core_user_id)
            ->whereNull('cancelled_at')->when($selectedRun, fn ($q) => $q->whereKey($selectedRun->id))
            ->with(['practiceDomain', 'practiceDomainOption', 'practiceSite.practiceDomainOption', 'enrollment',
                'attendanceRecords.correctionRequests', 'logbookEntries'])
            ->latest()->get();
        abort_if($selectedRun && $runs->isEmpty(), 403);
        $domains = $runs->pluck('practiceDomain')->filter()->unique('id')->sortBy('name');
        if ($request->filled('domain')) {
            $runs = $runs->where('practice_domain_id', $request->integer('domain'));
        }
        $search = mb_strtolower(trim($request->string('q')->toString()));
        $groups = $runs->toBase()->mapWithKeys(function ($run) use ($request, $search) {
            $name = $run->studentDisplayName().' '.$run->studentDisplaySecondary().' '.$run->practiceSite?->name;
            $matched = str_contains(mb_strtolower($name), $search);
            $items = PkpaDailyActivity::forRun($run)->filter(fn ($day) =>
                (! $request->filled('date_from') || $day->date >= $request->input('date_from'))
                && (! $request->filled('date_to') || $day->date <= $request->input('date_to'))
                && ($matched || str_contains(mb_strtolower($day->logbook?->title.' '.$day->logbook?->activity_summary), $search)));
            return $matched || $items->isNotEmpty() ? [$run->id => $items] : [];
        });
        $runs = $runs->whereIn('id', $groups->keys());
        $history = $groups->flatten(1)->sortByDesc('date');
        $pending = $history->filter->pending();
        $unfinished = $history->reject->complete();
        $tab = match ($request->query('tab', $request->query('view'))) {
            'overview' => 'overview',
            'history', 'logbooks', 'all' => 'history',
            'attendance' => $request->query('attendance_status', 'ready') === 'ready' ? 'validation' : 'history',
            'validation', 'ready' => 'validation',
            default => $pending->isNotEmpty() ? 'validation' : 'overview',
        };
        $status = $request->query('status', match ($request->query('attendance_status')) {
            'completed' => 'attendance_approved',
            'revision' => 'attendance_revision',
            default => null,
        });
        $items = $tab === 'validation' ? $pending : $history->filter(fn ($day) => match ($status) {
            'attendance_approved' => $day->attendance?->submission_status === 'approved',
            'attendance_revision' => in_array($day->attendance?->submission_status, ['revision_requested', 'rejected'], true),
            'completed' => $day->complete(),
            'unfinished' => ! $day->complete(),
            'missing' => ! $day->attendance || (! $day->logbook && ! $day->exempt()),
            'revision' => in_array($day->attendance?->submission_status, ['revision_requested', 'rejected'], true)
                || in_array($day->logbook?->status, ['revision_requested', 'rejected'], true),
            default => true,
        });
        $page = min(max(1, $request->integer('page')), max(1, (int) ceil($items->count() / 20)));
        $days = new LengthAwarePaginator($items->forPage($page, 20)->values(), $items->count(), 20, $page,
            ['path' => $request->url(), 'query' => ['tab' => $tab] + $request->except('page')]);

        return view('internal-supervisor.pkpa-operations.index',
            compact('runs', 'domains', 'groups', 'history', 'pending', 'unfinished', 'days', 'tab', 'status', 'selectedRun'));
    }

    public function approveDays(Request $request, PkpaAttendanceService $attendance): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['required', 'string', 'distinct', 'regex:/^\d+:\d{4}-\d{2}-\d{2}:\d+:\d+:\d+:\d+$/D'],
            'comments' => ['nullable', 'string', 'max:1000'],
        ]);
        $actor = $request->user();
        sort($data['ids'], SORT_STRING);
        DB::transaction(function () use ($actor, $data, $attendance) {
            foreach ($data['ids'] as $selection) {
                [$runId, $date] = explode(':', $selection);
                $run = PkpaRotationRun::forSupervisor('internal', $actor->core_user_id)
                    ->whereNull('cancelled_at')->lockForUpdate()->find($runId);
                abort_unless($run, 403);
                $record = $run->attendanceRecords()->whereDate('attendance_date', $date)
                    ->where('submission_status', '!=', 'draft')->lockForUpdate()->first();
                $entry = $run->logbookEntries()->whereDate('entry_date', $date)
                    ->where('status', '!=', 'draft')->lockForUpdate()->first();
                $day = new PkpaDailyActivity($run, $date, $record, $entry);
                if ($day->selection() !== $selection || (! $day->attendanceReady() && ! $day->logbookReady())) {
                    throw ValidationException::withMessages(['ids' => 'Data harian berubah. Periksa ulang pilihan. Tidak ada validasi yang disimpan.']);
                }
                if ($day->attendanceReady()) {
                    $attendance->review($record, 'approved', $data['comments'] ?? null, $actor);
                }
                if ($day->logbookReady()) {
                    $this->logbooks->internalReview($entry, 'approved', $data['comments'] ?? null, $actor);
                }
            }
        });

        return back()->with('status', count($data['ids']).' catatan harian berhasil divalidasi.');
    }

    public function reviewLogbook(Request $request, PkpaLogbookEntry $entry): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:approved,revision_requested,rejected'],
            'comments' => ['nullable', 'string', 'max:1500'],
        ]);
        $this->logbooks->internalReview($entry, $data['action'], $data['comments'] ?? null, $request->user());

        return redirect()->route('internal-supervisor.pkpa-operations.show', [
            'run' => $entry->pkpa_rotation_run_id,
            'view' => 'ready',
            'logbook' => $entry->id,
        ])->with('status', $data['action'] === 'approved'
            ? 'Validasi final tersimpan. Logbook ini sudah dikunci dan tidak dapat divalidasi ulang.'
            : 'Keputusan tersimpan. Mahasiswa dapat melihat catatan tindak lanjut.');
    }

    public function bulkApprove(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['required', 'integer', 'distinct'],
            'comments' => ['nullable', 'string', 'max:1500'],
        ]);
        DB::transaction(function () use ($request, $data) {
            $entries = PkpaLogbookEntry::whereIn('id', $data['ids'])->orderBy('id')->lockForUpdate()->get();
            if ($entries->count() !== count($data['ids'])) {
                throw ValidationException::withMessages(['ids' => 'Sebagian logbook tidak tersedia. Muat ulang antrean.']);
            }
            foreach ($entries as $entry) {
                $this->logbooks->internalReview($entry, 'approved', $data['comments'] ?? null, $request->user());
            }
        });

        return back()->with('status', count($data['ids']).' logbook berhasil divalidasi dan dikunci.');
    }

    public function downloadAttachment(Request $request, PkpaLogbookAttachment $attachment)
    {
        return $this->logbooks->downloadResponse($attachment, $request->user());
    }

    public function reviewAttendance(Request $request, PkpaAttendanceRecord $record, PkpaAttendanceService $attendance): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', 'in:approved,revision_requested,rejected'], 'notes' => ['nullable', 'string', 'max:1000']]);
        $attendance->review($record, $data['action'], $data['notes'] ?? null, $request->user());

        return back()->with('status', 'Keputusan presensi tersimpan.');
    }

    public function bulkApproveAttendance(Request $request, PkpaAttendanceService $attendance): RedirectResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:100'], 'ids.*' => ['required', 'integer', 'distinct'], 'comments' => ['nullable', 'string', 'max:1000']]);
        DB::transaction(function () use ($request, $data, $attendance) {
            $records = PkpaAttendanceRecord::whereIn('id', $data['ids'])->orderBy('id')->lockForUpdate()->get();
            if ($records->count() !== count($data['ids'])) {
                throw ValidationException::withMessages(['ids' => 'Sebagian presensi tidak tersedia. Muat ulang antrean.']);
            }
            foreach ($records as $record) {
                $attendance->review($record, 'approved', $data['comments'] ?? null, $request->user());
            }
        });

        return back()->with('status', count($data['ids']).' presensi berhasil disetujui.');
    }

    public function reviewAttendanceCorrection(Request $request, PkpaAttendanceCorrectionRequest $correction, PkpaAttendanceService $attendance): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', 'in:approved,rejected'], 'notes' => ['nullable', 'string', 'max:1000']]);
        $attendance->reviewCorrection($correction, $data['action'], $data['notes'] ?? null, $request->user());

        return back()->with('status', 'Keputusan koreksi presensi tersimpan.');
    }
}
