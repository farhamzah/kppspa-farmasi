<?php

namespace App\Http\Controllers\Management;

use App\Exports\PkpaCompreScheduleExport;
use App\Http\Controllers\Controller;
use App\Models\PkpaCompreExternalScore;
use App\Models\PkpaCompreSession;
use App\Models\PkpaProgram;
use App\Models\PkpaRotationReportVersion;
use App\Services\PkpaComprePortfolioReadiness;
use App\Services\PkpaCompreScheduleReport;
use App\Services\PkpaCompreScheduleService;
use App\Services\PkpaRotationReportService;
use App\Support\PkpaComprePolicy;
use App\Support\SimplePdfReport;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

class PkpaCompreSessionController extends Controller
{
    public function index(Request $request, PkpaCompreScheduleService $schedule, PkpaCompreScheduleReport $report, PkpaComprePortfolioReadiness $readiness)
    {
        $programId = $request->integer('program_id');
        $filters = $this->filters($request);
        $base = $report->programSessions($programId);
        $matching = $report->filtered(clone $base, array_diff_key($filters, ['status' => true]))->reorder();
        $total = (clone $matching)->count();
        $verified = $matching->verified()->count();
        $sessions = $report->filtered($base, $filters)
            ->with('enrollment.program', 'externalScore.examinerLink', 'internalScores')->paginate(40)->withQueryString();
        $progress = $readiness->forSessions($sessions->getCollection());
        $external = PkpaCompreExternalScore::whereHas('examinerLink', fn ($q) => $q->whereNull('revoked_at')
            ->where('expires_at', '>', now())->when($programId, fn ($q) => $q->where('pkpa_program_id', $programId)))
            ->whereDoesntHave('linkedSession')->with('examinerLink')->orderBy('student_name_snapshot')->get();

        return view('management.pkpa-compre.sessions', [
            'programs' => PkpaProgram::orderByDesc('is_active')->latest('id')->get(['id', 'code']),
            'sessions' => $sessions, 'externalScores' => $external, 'programId' => $programId, 'filters' => $filters, 'progress' => $progress,
            'counts' => ['all' => $total, 'draft' => $total - $verified, 'verified' => $verified],
            'assessors' => $schedule->assessors()->orderBy('name')->get(),
        ]);
    }

    public function reportPreview(Request $request, PkpaCompreScheduleReport $report)
    {
        return response()->view('management.pkpa-compre.schedule-report', $report->data($request->integer('program_id'), $this->filters($request)) + [
            'printMode' => $request->boolean('print'),
        ], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function reportPdf(Request $request, PkpaCompreScheduleReport $report)
    {
        $data = $report->data($request->integer('program_id'), $this->filters($request));
        $metadata = array_map(fn ($value) => Str::limit($value, 55), $data['metadata']);

        return response(SimplePdfReport::table($data['title'], $metadata, $data['headings'], $data['rows']), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="jadwal-sidang-komprehensif-pkpa.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function reportExcel(Request $request, PkpaCompreScheduleReport $report)
    {
        $data = $report->data($request->integer('program_id'), $this->filters($request));

        return Excel::download(new PkpaCompreScheduleExport($data['rows'], $data['metadata']), 'jadwal-sidang-komprehensif-pkpa.xlsx', headers: ['Cache-Control' => 'private, no-store']);
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'stage' => ['nullable', 'in:I,II'],
            'q' => ['nullable', 'string', 'max:150'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['nullable', 'in:draft,verified'],
        ]);
    }

    public function store(Request $request, PkpaCompreScheduleService $schedule)
    {
        $rules = [
            'external_score_id' => ['required', 'integer', 'min:1'],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'room_number' => ['nullable', 'alpha_dash:ascii', 'max:20'],
            'internal_one' => ['required', 'integer', 'different:internal_two,chair'],
            'internal_two' => ['required', 'integer', 'different:chair'],
            'chair' => ['required', 'integer'],
        ];
        $session = $schedule->schedule($request->validate($rules), $request->user());

        return redirect()->route('management.pkpa-compre.sessions.show', $session)->with('status', 'Jadwal draf dan panel tersimpan.');
    }

    public function verifyEligibility(Request $request, PkpaCompreSession $session, PkpaCompreScheduleService $schedule)
    {
        $rules = [
            'checks' => ['sometimes', 'array:'.implode(',', array_keys(PkpaComprePolicy::CHECKS))],
            'same_rubric' => ['sometimes', 'accepted'],
            'intent' => ['sometimes', 'in:save-ia,submit'],
            'ia' => ['required_if:intent,save-ia', 'boolean'],
        ];
        foreach (array_keys(PkpaComprePolicy::CHECKS) as $check) {
            $rules['checks.'.$check] = ['sometimes', 'accepted'];
        }
        $data = $request->validate($rules);
        if (PkpaComprePolicy::usesPortfolioOnly($session)) {
            $saveIa = ($data['intent'] ?? null) === 'save-ia';
            $schedule->verifyEligibility($session, ['same_rubric' => $data['same_rubric'] ?? false], $request->user(), ! $saveIa, $saveIa ? (bool) $data['ia'] : null);

            return redirect()->route('management.pkpa-compre.sessions.show', $session)->with('status', $saveIa ? 'Status IA tersimpan. Jadwal tidak berubah.' : 'Sidang diajukan. Jadwal sudah tampil.');
        }
        $verified = $schedule->verifyEligibility($session, $data['checks'] ?? [], $request->user());

        return redirect()->route('management.pkpa-compre.sessions.show', $session)->with('status', $verified ? 'Semua syarat terverifikasi. Jadwal dan akses penilaian tampil.' : 'Hasil pemeriksaan tersimpan. Jadwal masih draf.');
    }

    public function submitReady(Request $request, PkpaCompreScheduleService $schedule)
    {
        $data = $request->validate([
            'sessions' => ['required', 'array', 'list', 'max:40'],
            'sessions.*' => ['required', 'integer', 'distinct'],
        ]);
        $sessions = $schedule->portfolioOnlySessions()->whereKey($data['sessions'])->get();
        $submitted = $schedule->submitReadyPortfolios($sessions, $request->user());
        $notSubmitted = count($data['sessions']) - $submitted;

        return redirect()->route('management.pkpa-compre.sessions.index')->with('status', $submitted.' sidang diajukan.'.($notSubmitted ? ' '.$notSubmitted.' tidak diajukan; periksa status terbaru.' : ''));
    }

    public function show(PkpaCompreSession $session, PkpaComprePortfolioReadiness $readiness)
    {
        $session->load('enrollment.program', 'externalScore.examinerLink', 'internalScores.events');
        $runs = $session->stage === 'II' ? collect() : $readiness->runsByEnrollment([$session->pkpa_enrollment_id])->get($session->pkpa_enrollment_id, collect());
        $portfolioOnly = PkpaComprePolicy::usesPortfolioOnly($session);
        $progress = $readiness->forSessions(collect([$session]))->get($session->id);
        $scans = array_filter($progress['uploaded'] ?? [], fn ($document) => $document instanceof \App\Models\PkpaPortfolioSignedDocument);

        return view('management.pkpa-compre.session', [
            'session' => $session, 'summary' => PkpaComprePolicy::summary($session), 'runs' => $runs,
            'portfolioOnly' => $portfolioOnly, 'uploaded' => $progress['uploaded'] ?? [], 'scans' => $scans,
            'blocker' => $progress['blocker'] ?? null,
            'replacementAssessors' => app(PkpaCompreScheduleService::class)->assessors()->orderBy('name')->get(),
            'replacementConflictSessions' => PkpaCompreSession::where('id', '!=', $session->id)
                ->where('starts_at', '<', $session->ends_at)->where('ends_at', '>', $session->starts_at)
                ->with('externalScore')->orderBy('starts_at')->get(),
            'replacementLinks' => \App\Models\PkpaCompreExaminerLink::where('pkpa_program_id', $session->enrollment->pkpa_program_id)
                ->where('stage', $session->stage)->whereDate('exam_date', $session->starts_at->toDateString())
                ->whereNull('revoked_at')->where('expires_at', '>', now())->where('expires_at', '>', $session->ends_at)
                ->whereDoesntHave('scores', fn ($q) => $q->where('pkpa_enrollment_id', $session->pkpa_enrollment_id))
                ->orderBy('examiner_name')->get(),
        ]);
    }

    public function replaceAssessor(Request $request, PkpaCompreSession $session, \App\Services\PkpaCompreReplacementService $service)
    {
        $newExternal = $request->input('slot') === 'external' && ! $request->filled('replacement_link_id');
        $request->merge(['reason' => trim((string) $request->input('reason')),
            'examiner_name' => trim((string) $request->input('examiner_name')), 'institution' => trim((string) $request->input('institution'))]);
        $data = $request->validate([
            'slot' => ['required', \Illuminate\Validation\Rule::in(array_merge(['external', 'chair'], array_keys(PkpaComprePolicy::slots($session))))],
            'score_id' => ['required', 'integer'], 'version' => ['required', 'integer', 'min:1'],
            'replacement_user_id' => ['required_unless:slot,external', 'nullable', 'integer'],
            'replacement_link_id' => ['nullable', 'integer'],
            'examiner_name' => [\Illuminate\Validation\Rule::requiredIf($newExternal), 'nullable', 'string', 'max:200'],
            'institution' => [\Illuminate\Validation\Rule::requiredIf($newExternal), 'nullable', 'string', 'max:200'],
            'expires_at' => [\Illuminate\Validation\Rule::requiredIf($newExternal), 'nullable', 'date_format:Y-m-d\TH:i'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'], 'confirm' => ['accepted'],
            'allow_conflict' => ['sometimes', 'boolean'],
            'conflict_session_id' => ['required_if:allow_conflict,1', 'nullable', 'integer'],
            'actual_departure' => ['required_if:allow_conflict,1', 'nullable', 'date_format:Y-m-d\TH:i'],
            'actual_arrival' => ['required_if:allow_conflict,1', 'nullable', 'date_format:Y-m-d\TH:i'],
            'conflict_reason' => ['required_if:allow_conflict,1', 'nullable', 'string', 'min:10', 'max:1000'],
        ]);
        $service->replace($session, $data, $request->user());

        return redirect()->route('management.pkpa-compre.sessions.show', $session)
            ->with('status', 'Penguji diganti untuk sesi ini. Nilai dan jadwal lain tetap. Surat lama yang terdampak dibatalkan dan drafnya diperbarui. Buat draf untuk pengganti bila belum ada, lalu periksa dan sahkan kembali.');
    }

    public function downloadReport(Request $request, PkpaRotationReportVersion $version, PkpaRotationReportService $reports)
    {
        return $reports->downloadVersion($version, $request->user());
    }

    public function invitation(PkpaCompreSession $session)
    {
        return view('management.pkpa-compre.invitation', ['session' => $session->load('externalScore.examinerLink', 'internalScores')]);
    }
}
