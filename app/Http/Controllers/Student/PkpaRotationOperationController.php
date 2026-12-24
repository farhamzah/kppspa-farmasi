<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\PkpaAttendanceRecord;
use App\Models\PkpaLogbookAttachment;
use App\Models\PkpaLogbookEntry;
use App\Models\PkpaRotationRun;
use App\Services\PkpaAttendanceService;
use App\Services\PkpaLogbookService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PkpaRotationOperationController extends Controller
{
    public function __construct(private readonly PkpaAttendanceService $attendance, private readonly PkpaLogbookService $logbooks) {}

    public function index(Request $request): View
    {
        return view('student.pkpa-operations.index', [
            'runs' => PkpaRotationRun::forStudent($request->user()->core_user_id)
                ->with(['practiceDomain', 'practiceSite', 'progressSnapshots' => fn ($query) => $query->latest('snapshot_date')->limit(1)])
                ->withCount(['attendanceRecords', 'logbookEntries',
                    'logbookEntries as logbook_revision_count' => fn ($q) => $q->where('status', 'revision_requested'),
                    'attendanceRecords as attendance_revision_count' => fn ($q) => $q->where('submission_status', 'revision_requested'),
                ])
                ->latest()
                ->get(),
        ]);
    }

    public function show(Request $request, PkpaRotationRun $run): View
    {
        abort_unless(
            $run->loadMissing('enrollment', 'currentAssignment')->belongsToStudentCoreUser($request->user()->core_user_id),
            403
        );

        $this->logbooks->restoreHiddenSubmittedEntries($run, $request->user());

        return view('student.pkpa-operations.show', [
            'run' => $run->load([
                'enrollment',
                'currentAssignment.supervisors',
                'practiceDomain',
                'practiceSite',
                'supervisorHistories',
                'progressSnapshots' => fn ($query) => $query->latest('snapshot_date')->limit(1),
                'attendanceRecords.correctionRequests',
                'logbookEntries.attachments',
                'logbookEntries.reviews.reviewer',
            ]),
        ]);
    }

    public function saveDay(Request $request, PkpaRotationRun $run): RedirectResponse
    {
        abort_unless($run->loadMissing('enrollment', 'currentAssignment')
            ->belongsToStudentCoreUser($request->user()->core_user_id), 403);
        $data = $request->validate([
            'mode' => ['required', 'in:both,attendance,logbook'],
            'attendance_date' => ['required', 'date_format:Y-m-d'],
            'submission_action' => ['required', 'in:draft,submit'],
            'attendance_record_id' => ['nullable', 'integer'],
            'id' => ['nullable', 'integer'],
        ]);
        $date = $data['attendance_date'];
        $action = $data['submission_action'];
        $withAttendance = $data['mode'] !== 'logbook';
        $withLogbook = $data['mode'] === 'logbook' || ($data['mode'] === 'both' && $request->input('attendance_type') === 'present');

        DB::transaction(function () use ($request, $run, $date, $action, $withAttendance, $withLogbook) {
            PkpaRotationRun::whereKey($run->id)->lockForUpdate()->firstOrFail();
            if ($withAttendance) {
                $this->checkDayTarget($run->attendanceRecords(), 'attendance_date', $date, $request->integer('attendance_record_id'));
                $this->persistAttendance($request, $run, $action, true);
            }
            if ($withLogbook) {
                $this->checkDayTarget($run->logbookEntries(), 'entry_date', $date, $request->integer('id'));
                $request->merge(['entry_date' => $date]);
                $this->persistLogbook($request, $run, $action);
            }
        });

        $label = $withAttendance && $withLogbook ? 'Presensi dan logbook' : ($withAttendance ? 'Presensi' : 'Logbook');

        return back()->with('status', $label.($action === 'submit' ? ' berhasil dikirim.' : ' disimpan sebagai draf.'));
    }

    private function checkDayTarget(\Illuminate\Database\Eloquent\Relations\HasMany $records, string $column, string $date, int $id): void
    {
        if ($id && ! (clone $records)->whereKey($id)->lockForUpdate()->first()) {
            throw ValidationException::withMessages([$column => 'Catatan tidak ditemukan pada rotasi ini. Muat ulang halaman.']);
        }
        $existing = $records->whereDate($column, $date)->lockForUpdate()->first();
        if ($existing && $existing->id !== $id) {
            $label = $column === 'attendance_date' ? 'Presensi' : 'Logbook';
            throw ValidationException::withMessages([$column => $label.' sudah ada di tanggal ini. Buka riwayat untuk mengedit atau lengkapi bagian yang belum ada.']);
        }
    }

    private function persistAttendance(Request $request, PkpaRotationRun $run, string $submissionAction, bool $daily = false): PkpaAttendanceRecord
    {
        $data = $request->validate([
            'id' => ['nullable', 'integer'],
            'attendance_record_id' => ['nullable', 'integer'],
            'attendance_date' => ['required', 'date'],
            'attendance_type' => ['required', 'in:present,sick,permit,institution_closed'],
            'check_in_time' => ['nullable', 'date_format:H:i'],
            'check_out_time' => ['nullable', 'date_format:H:i'],
            'student_notes' => ['nullable', 'string', 'max:1000'],
        ]);
        if ($daily || isset($data['attendance_record_id'])) {
            $data['id'] = $data['attendance_record_id'] ?? null;
        }
        if ($data['attendance_type'] !== 'present') {
            $data['check_in_time'] = $data['check_out_time'] = null;
        }
        $record = $this->attendance->save($run, $data, $request->user());

        if ($submissionAction === 'submit') {
            return $this->attendance->submit($record, $request->user());
        }

        return $record;
    }

    private function persistLogbook(Request $request, PkpaRotationRun $run, string $submissionAction): PkpaLogbookEntry
    {
        $data = $request->validate([
            'id' => ['nullable', 'integer'],
            'entry_date' => ['required', 'date'],
            'title' => ['required', 'string', 'max:255'],
            'activity_summary' => ['required', 'string'],
            'learning_outcomes' => ['required', 'string'],
            'reflection' => ['required', 'string'],
            'problems_encountered' => ['nullable', 'string'],
            'follow_up_plan' => ['nullable', 'string'],
            'practice_minutes' => ['nullable', 'integer', 'min:0'],
            'evidence_links' => ['nullable', 'array', 'max:10'],
            'evidence_links.*.external_url' => ['nullable', 'string', 'max:4096'],
            'evidence_links.*.link_label' => ['nullable', 'string', 'max:255'],
        ]);

        return DB::transaction(function () use ($run, $data, $request, $submissionAction) {
            $entry = $this->logbooks->save($run, $data, $request->user());

            foreach ($data['evidence_links'] ?? [] as $link) {
                if (filled($link['external_url'] ?? null)) {
                    $this->logbooks->storeExternalLink($entry, $link, $request->user());
                }
            }

            if ($submissionAction === 'submit') {
                return $this->logbooks->submit($entry, $request->user());
            }

            return $entry;
        });
    }

    public function saveAttendance(Request $request, PkpaRotationRun $run): RedirectResponse
    {
        $submissionAction = $request->validate([
            'submission_action' => ['nullable', 'in:draft,submit'],
        ])['submission_action'] ?? 'draft';

        $record = $this->persistAttendance($request, $run, $submissionAction);

        if ($submissionAction === 'submit') {
            return back()->with('status', 'Presensi berhasil dikirim ke Pembimbing Dalam.');
        }

        return back()->with('status', 'Presensi disimpan sebagai draft.')->with('attendance_id', $record->id);
    }

    public function submitAttendance(Request $request, PkpaAttendanceRecord $record): RedirectResponse
    {
        $this->attendance->submit($record, $request->user());

        return back()->with('status', 'Presensi dikirim ke Pembimbing Dalam.');
    }

    public function deleteAttendance(Request $request, PkpaAttendanceRecord $record): RedirectResponse
    {
        $this->attendance->deleteDraft($record, $request->user());

        return back()->with('status', 'Presensi draft berhasil dihapus.');
    }

    public function requestCorrection(Request $request, PkpaAttendanceRecord $record): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
            'check_in_time' => ['nullable', 'date_format:H:i'],
            'check_out_time' => ['nullable', 'date_format:H:i'],
            'student_notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $reason = $data['reason'];
        unset($data['reason']);
        $this->attendance->requestCorrection($record, $data, $reason, $request->user());

        return back()->with('status', 'Pengajuan koreksi presensi dikirim.');
    }

    public function saveLogbook(Request $request, PkpaRotationRun $run): RedirectResponse
    {
        $submissionAction = $request->validate([
            'submission_action' => ['nullable', 'in:draft,submit'],
        ])['submission_action'] ?? 'draft';

        $entry = $this->persistLogbook($request, $run, $submissionAction);

        if ($submissionAction === 'submit') {
            return back()->with('status', 'Logbook berhasil dikirim ke Pembimbing Dalam.');
        }

        return back()->with('status', 'Logbook disimpan sebagai draft.')->with('logbook_id', $entry->id);
    }

    public function submitLogbook(Request $request, PkpaLogbookEntry $entry): RedirectResponse
    {
        $this->logbooks->submit($entry, $request->user());

        return back()->with('status', 'Logbook dikirim ke Pembimbing Dalam.');
    }

    public function deleteLogbook(Request $request, PkpaLogbookEntry $entry): RedirectResponse
    {
        $this->logbooks->deleteDraft($entry->load('attachments'), $request->user());

        return back()->with('status', 'Logbook draft berhasil dihapus.');
    }

    public function uploadAttachmentLink(Request $request, PkpaLogbookEntry $entry): RedirectResponse
    {
        $data = $request->validate([
            'external_url' => ['required', 'string', 'max:4096'],
            'link_label' => ['nullable', 'string', 'max:255'],
        ]);

        $this->logbooks->storeExternalLink($entry, $data, $request->user());

        return back()->with('status', 'Tautan bukti logbook tersimpan.');
    }

    public function downloadAttachment(Request $request, PkpaLogbookAttachment $attachment)
    {
        return $this->logbooks->downloadResponse($attachment, $request->user());
    }
}
