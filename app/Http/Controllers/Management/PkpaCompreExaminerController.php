<?php

namespace App\Http\Controllers\Management;

use App\Http\Controllers\Controller;
use App\Models\PkpaCompreExaminerLink;
use App\Models\PkpaCompreExternalScore;
use App\Models\PkpaCompreScoreEvent;
use App\Models\PkpaEnrollment;
use App\Models\PkpaProgram;
use App\Services\PkpaCompreExternalService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PkpaCompreExaminerController extends Controller
{
    public function index(Request $request)
    {
        $programs = PkpaProgram::orderByDesc('id')->get();
        $programId = $request->integer('program_id') ?: $programs->first()?->id;

        return view('management.pkpa-compre.index', [
            'programs' => $programs, 'programId' => $programId,
            'students' => PkpaEnrollment::where('pkpa_program_id', $programId)->whereIn('status', ['active', 'completed'])->orderBy('student_name_snapshot')->get(),
            'links' => PkpaCompreExaminerLink::where('pkpa_program_id', $programId)->withCount(['scores', 'scores as submitted_count' => fn ($q) => $q->where('status', 'submitted')])->latest()->paginate(15)->withQueryString(),
        ]);
    }

    public function store(Request $request, PkpaCompreExternalService $service)
    {
        $data = $request->validate([
            'pkpa_program_id' => ['required', Rule::exists('pkpa_programs', 'id')->whereNull('deleted_at')],
            'stage' => ['sometimes', 'in:I,II'],
            'exam_label' => ['required_without:stage', 'string', 'max:150'], 'exam_date' => ['required', 'date_format:Y-m-d'],
            'examiner_name' => ['required', 'string', 'max:200'], 'institution' => ['required', 'string', 'max:200'],
            'contact' => ['nullable', 'string', 'max:200'],
            'expires_at' => ['required', 'date', 'after:now', 'after_or_equal:exam_date', 'before:'.now()->addDays(90)->toDateString()],
            'enrollment_ids' => ['required', 'array', 'min:1', 'max:100'], 'enrollment_ids.*' => ['required', 'integer', 'distinct'],
        ]);
        if (isset($data['stage'])) {
            $data['exam_label'] = 'Sidang Komprehensif PKPA Tahap '.$data['stage'];
        }
        [$link, $token] = $service->issue($data, $request->user());

        return redirect()->route('management.pkpa-compre.show', $link)->with('issued_link', route('pkpa-compre.external.open', $token))->with('status', 'Tautan penilaian dibuat.');
    }

    public function show(PkpaCompreExaminerLink $link)
    {
        return view('management.pkpa-compre.show', ['link' => $link->load(['program', 'scores.events']),
            'events' => PkpaCompreScoreEvent::where('examiner_link_id', $link->id)->latest('id')->get()]);
    }

    public function revoke(Request $request, PkpaCompreExaminerLink $link, PkpaCompreExternalService $service)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1500']]);
        $service->changeLink($link, $request->user(), $data['reason']);

        return redirect()->route('management.pkpa-compre.show', $link)->with('status', 'Tautan dicabut. Nilai dan riwayat tetap tersimpan.');
    }

    public function replace(Request $request, PkpaCompreExaminerLink $link, PkpaCompreExternalService $service)
    {
        $validator = validator($request->all(), ['reason' => ['required', 'string', 'max:1500'],
            'expires_at' => ['required', 'date', 'after:now', 'before:'.now()->addDays(90)->toDateString()]]);
        if ($validator->fails()) {
            throw (new \Illuminate\Validation\ValidationException($validator))
                ->redirectTo(route('management.pkpa-compre.show', $link));
        }
        $data = $validator->validated();
        $linkToken = $service->changeLink($link, $request->user(), $data['reason'], $data['expires_at']);

        return redirect()->route('management.pkpa-compre.show', $link)->with('issued_link', route('pkpa-compre.external.open', $linkToken))->with('status', 'Tautan pengganti dibuat. Tautan dan sesi lama tidak berlaku.');
    }

    public function reopen(Request $request, PkpaCompreExternalScore $score, PkpaCompreExternalService $service)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1500']]);
        $service->reopen($score, $data['reason'], $request->user());

        return back()->with('status', 'Penilaian dibuka untuk koreksi oleh penguji.');
    }

    public function manageSelected(Request $request, PkpaCompreExternalService $service)
    {
        $data = $request->validate([
            'program_id' => ['required', 'integer', 'exists:pkpa_programs,id'],
            'link_ids' => ['required', 'array', 'min:1', 'max:100'],
            'link_ids.*' => ['required', 'integer', 'distinct'],
            'action' => ['required', 'in:replace,revoke'],
            'reason' => ['required', 'string', 'max:1500'], 'confirm' => ['accepted'],
            'expires_at' => ['exclude_unless:action,replace', 'required', 'date', 'after:now', 'before:'.now()->addDays(90)->toDateString()],
        ]);
        $count = \Illuminate\Support\Facades\DB::transaction(function () use ($data, $request, $service) {
            $links = PkpaCompreExaminerLink::where('pkpa_program_id', $data['program_id'])
                ->whereIn('id', $data['link_ids'])->orderBy('id')->lockForUpdate()->get();
            abort_unless($links->count() === count($data['link_ids']), 422, 'Pilihan tautan tidak cocok dengan program.');
            foreach ($links as $link) {
                $service->changeLink($link, $request->user(), $data['reason'], $data['action'] === 'replace' ? $data['expires_at'] : null);
            }
            return $links->count();
        });
        return redirect()->route('management.pkpa-compre.index', ['program_id' => $data['program_id']])
            ->with('status', $count.' tautan '.($data['action'] === 'replace' ? 'diganti. Bagikan tautan baru dan unduh ulang PDF undangan yang memuat tautan lama.' : 'dicabut.').' Nilai dan penugasan tetap tersimpan. Tidak ada pesan dikirim.');
    }
}
