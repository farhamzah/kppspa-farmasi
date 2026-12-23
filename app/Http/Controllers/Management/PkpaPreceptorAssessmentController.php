<?php

namespace App\Http\Controllers\Management;

use App\Http\Controllers\Controller;
use App\Models\PkpaEnrollment;
use App\Models\PkpaPreceptorAssessmentLink;
use App\Models\PkpaProgram;
use App\Models\PkpaRotationComponentScore;
use App\Services\PkpaAuditService;
use App\Services\PkpaPreceptorLinkService;
use App\Services\PkpaRotationAssessmentService;
use App\Support\PkpaPreceptorAssessment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class PkpaPreceptorAssessmentController extends Controller
{
    public function index(Request $request, PkpaPreceptorLinkService $links)
    {
        $filters = $request->validate([
            'program_id' => ['nullable', 'integer', 'min:1'],
            'q' => ['nullable', 'string', 'max:120'],
            'tab' => ['nullable', 'in:matrix,links'],
        ]);
        $programs = PkpaProgram::orderByDesc('is_active')->latest('id')->get(['id', 'code']);
        $programId = (int) ($filters['program_id'] ?? $programs->first()?->id);
        $tab = $filters['tab'] ?? 'matrix';
        $students = $tab === 'matrix' ? PkpaEnrollment::where('pkpa_program_id', $programId)
            ->whereIn('status', ['active', 'on_hold', 'completed'])
            ->when(filled($filters['q'] ?? null), fn ($q) => $q->where(fn ($q) => $q
                ->where('student_name_snapshot', 'like', '%'.trim($filters['q']).'%')
                ->orWhere('student_number', 'like', '%'.trim($filters['q']).'%')))
            ->orderBy('student_name_snapshot')->orderBy('id')->paginate(25)->withQueryString() : null;
        $scores = $students?->isNotEmpty()
            ? $links->scoreQuery($programId)->whereHas('assessment.rotationRun', fn ($q) => $q->whereIn('pkpa_enrollment_id', $students->modelKeys()))
                ->get()->groupBy(fn ($score) => $score->assessment->rotationRun->pkpa_enrollment_id)
                ->map(fn ($scores) => $scores->groupBy(fn ($score) => match (PkpaPreceptorAssessment::keyFor($score->assessment->rotationRun)) {
                    'PKM', 'DINKES', 'LOKAPOM' => 'PEM',
                    default => $score->assessment->rotationRun->practiceDomain?->code,
                }))
            : collect();

        return view('management.pkpa-preceptor.index', [
            'tab' => $tab, 'filters' => $filters, 'programs' => $programs, 'programId' => $programId,
            'students' => $students, 'scores' => $scores,
            'groups' => $tab === 'links' ? $links->groups($programId) : collect(),
            'issuedLinks' => $tab === 'links' ? PkpaPreceptorAssessmentLink::where('pkpa_program_id', $programId)
                ->with('site')->withCount(['scores', 'scores as final_count' => fn ($q) => $q->whereIn('status', PkpaPreceptorAssessment::FINAL_STATES)])
                ->latest('id')->paginate(15)->withQueryString() : null,
        ]);
    }

    public function issue(Request $request, PkpaPreceptorLinkService $links)
    {
        $data = $request->validate([
            'program_id' => ['required', 'integer', 'min:1'],
            'score_id' => ['required', 'integer', 'min:1'],
            'score_ids' => ['required', 'array', 'list', 'min:1', 'max:200'],
            'score_ids.*' => ['required', 'integer', 'distinct', 'min:1'],
        ]);
        [$link, $access] = $links->issue((int) $data['program_id'], (int) $data['score_id'], $data['score_ids'], $request->user());

        return redirect()->route('management.pkpa-preceptor.index', ['tab' => 'links', 'program_id' => $link->pkpa_program_id])
            ->with('status', 'Tautan siap disalin. Tidak dikirim otomatis.')
            ->with('preceptor_access_url', route('external-preceptor.open', $access));
    }

    public function revoke(Request $request, PkpaPreceptorAssessmentLink $link, PkpaPreceptorLinkService $links)
    {
        $links->revoke($link, $request->user());

        return back()->with('status', 'Tautan dicabut. Nilai yang sudah masuk tidak berubah.');
    }

    public function recordTotal(Request $request, PkpaRotationComponentScore $score, PkpaRotationAssessmentService $assessments, PkpaPreceptorLinkService $links, PkpaAuditService $audit)
    {
        abort_unless($score->assessor?->assessor_type === 'field_supervisor', 404);
        $data = $request->validate([
            'score_version' => ['sometimes', 'required', 'integer', 'min:0'],
            'raw_score' => ['required', 'numeric', 'min:0'],
            'recording_basis' => ['required', 'string', 'max:1500'],
            'evidence' => ['required', 'file', 'mimetypes:application/pdf', 'max:10240'],
        ]);
        $path = null;
        try {
            DB::transaction(function () use ($score, $data, $request, $assessments, $audit, &$path) {
                $locked = PkpaRotationComponentScore::lockForUpdate()->findOrFail($score->id);
                abort_unless($locked->assessor?->assessor_type === 'field_supervisor', 404);
                if (isset($data['score_version']) && (int) $data['score_version'] !== (int) $locked->row_version) {
                    throw ValidationException::withMessages(['score' => 'Nilai sudah berubah sejak formulir dibuka. Muat ulang formulir sebelum menyimpan.']);
                }
                $before = ['score' => $locked->raw_score, 'source' => $locked->source_summary];
                $saved = $assessments->saveDirectScore($locked, (string) $data['raw_score'], null, $request->user());
                $path = $data['evidence']->storeAs('pkpa-preceptor-evidence/'.$score->id, Str::uuid().'.pdf', 'local');
                if (! $path) {
                    throw ValidationException::withMessages(['evidence' => 'Bukti PDF gagal disimpan.']);
                }
                $saved->update(['source_summary' => [
                    'method' => 'manual_hardcopy_total',
                    'basis' => $data['recording_basis'],
                    'evidence_path' => $path,
                    'recorded_by_core_user_id' => $request->user()->core_user_id,
                    'recorded_at' => now()->toIso8601String(),
                ]]);
                $assessments->submitScore($saved, $request->user());
                $audit->record($request->user(), 'pkpa_preceptor_hardcopy_total_recorded', $saved, $before, [
                    'score' => $saved->raw_score, 'assessor_name' => $saved->assessor?->name_snapshot, 'basis' => $data['recording_basis'],
                ]);
            });
        } catch (Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }
        $links->closeForScore($score);

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Total dari lembar fisik tersimpan dan terkunci.', 'final' => true]);
        }

        return back()->with('status', 'Total dari lembar fisik tersimpan dan terkunci.');
    }

    public function evidence(PkpaRotationComponentScore $score)
    {
        $path = data_get($score->source_summary, 'evidence_path');
        abort_unless(data_get($score->source_summary, 'method') === 'manual_hardcopy_total'
            && is_string($path) && str_starts_with($path, 'pkpa-preceptor-evidence/'.$score->id.'/')
            && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, 'Bukti-Penilaian-Preseptor.pdf', [
            'Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store',
        ]);
    }

    public function reopen(Request $request, PkpaRotationComponentScore $score, PkpaRotationAssessmentService $assessments, PkpaAuditService $audit)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1500']]);
        DB::transaction(function () use ($score, $data, $request, $assessments, $audit) {
            $score = PkpaRotationComponentScore::lockForUpdate()->findOrFail($score->id);
            abort_unless($score->assessor?->assessor_type === 'field_supervisor', 404);
            if ($score->status !== 'submitted' || $score->assessor->status === 'replaced'
                || $score->assessment?->locked_at || $score->assessment?->gradeResult()->exists()) {
                throw ValidationException::withMessages(['score' => 'Koreksi hanya tersedia sebelum nilai wahana difinalisasi dan untuk preseptor yang masih ditugaskan.']);
            }
            $audit->record($request->user(), 'pkpa_preceptor_score_reopened', $score, [
                'score' => $score->raw_score, 'source' => $score->source_summary,
            ], ['reason' => $data['reason']]);
            $score->update(['status' => 'draft', 'locked_at' => null, 'submitted_at' => null, 'row_version' => $score->row_version + 1]);
            $score->assessor->update(['status' => 'in_progress', 'locked_at' => null, 'submitted_at' => null]);
            $assessments->refreshCompletion($score->assessment, $request->user());
        }, 3);

        $message = 'Penilaian dibuka untuk koreksi. Tautan yang sudah ditutup tidak dibuka kembali.';

        return $request->expectsJson() ? response()->json(['message' => $message, 'final' => false]) : back()->with('status', $message);
    }
}
