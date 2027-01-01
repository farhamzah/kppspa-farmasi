<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Http\Requests\Student\SubmitExamRequestRequest;
use App\Models\KpAssignment;
use App\Models\PkpaCompreSession;
use App\Models\PkpaRotationRun;
use App\Services\KpExamService;
use App\Services\PkpaComprePortfolioReadiness;
use App\Support\PkpaComprePolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ExamRequestController extends Controller
{
    public function index(PkpaComprePortfolioReadiness $readiness): View
    {
        $assignment = $this->activeAssignment();
        $coreId = request()->user()->core_user_id;
        $compreRuns = PkpaRotationRun::query()->forStudent($coreId)
            ->where(fn ($q) => $q->where(fn ($first) => $first->forCompreDocuments())
                ->orWhere(fn ($second) => $second->forCompreDocuments('II')))
            ->whereHas('enrollment', fn ($q) => $q->whereIn('status', ['active', 'completed']))
            ->with('practiceDomain', 'program', 'rotationReport.currentVersion', 'currentPortfolio.latestSignedDocument')->orderBy('id')->get()
            ->groupBy('pkpa_enrollment_id');
        $secondRuns = $compreRuns->map(fn ($runs) => $runs->filter(fn ($run) => isset(PkpaComprePolicy::SECOND_DOMAINS[$run->compreVenueCode()])))
            ->filter(fn ($runs) => $runs->isNotEmpty());
        $firstRuns = $compreRuns->map(fn ($runs) => $runs->filter(fn ($run) => isset(PkpaComprePolicy::DOMAINS[$run->compreVenueCode()])))
            ->filter(fn ($runs) => $runs->isNotEmpty());
        $secondReports = $secondRuns->map(fn ($runs) => $readiness->secondStageScans($runs)->all());
        $pilotRuns = $firstRuns->filter(fn ($runs) => $runs->first()->program->code === PkpaComprePolicy::PORTFOLIO_ONLY_PROGRAM);
        $pilotReports = collect();
        if ($pilotRuns->isNotEmpty()) {
            $scans = $readiness->scansByEnrollment($pilotRuns->first()->first()->program, $pilotRuns->keys());
            $pilotReports = $pilotRuns->map(fn ($runs, $id) => $readiness->uploaded(
                $runs->keyBy(fn ($run) => $run->compreVenueCode()),
                $scans->get($id, []),
            ));
        }

        return view('student.exams.index', [
            'compreRuns' => $compreRuns,
            'pilotReports' => $pilotReports,
            'stageDocuments' => ['I' => [$firstRuns, $pilotReports], 'II' => [$secondRuns, $secondReports]],
            'iaDocuments' => \App\Models\PkpaCompreIaDocument::latestForEnrollments($secondRuns->keys()),
            'compreSessions' => filled($coreId) ? PkpaCompreSession::query()->verified()
                ->whereHas('enrollment', fn ($q) => $q->where('core_user_id', $coreId)
                    ->whereNull('deleted_at')->whereIn('status', ['active', 'completed']))
                ->orderBy('starts_at')->get() : collect(),
            'assignment' => $assignment?->load(['place', 'internalSupervisor.user', 'finalReport', 'examRequest.exam.examiner.user', 'examRequest.exam.examiners.user', 'examRequest.exam.supervisor.user']),
            'examRequest' => $assignment?->examRequest,
            'exam' => $assignment?->exam,
            'examEligibility' => $assignment?->examEligibility(),
        ]);
    }

    public function submit(SubmitExamRequestRequest $request, KpExamService $service): RedirectResponse
    {
        $service->submitRequest($request->user(), $this->activeAssignmentOrFail(), $request->request_note);

        return back()->with('status', 'Pengajuan ujian berhasil dikirim.');
    }

    public function cancel(): RedirectResponse
    {
        $assignment = $this->activeAssignmentOrFail();
        $examRequest = $assignment->examRequest;
        abort_unless($examRequest && in_array($examRequest->status, ['draft', 'diajukan', 'revisi'], true), 403);
        app(KpExamService::class)->cancelRequest(request()->user(), $examRequest, 'Dibatalkan oleh mahasiswa.');

        return back()->with('status', 'Pengajuan ujian berhasil dibatalkan.');
    }

    private function activeAssignment(): ?KpAssignment
    {
        return request()->user()->student?->assignments()->whereIn('status', ['aktif', 'berjalan'])->latest()->first();
    }

    private function activeAssignmentOrFail(): KpAssignment
    {
        $assignment = $this->activeAssignment();
        abort_unless($assignment, 403, 'Anda belum memiliki penempatan PKPA aktif.');

        return $assignment;
    }
}
