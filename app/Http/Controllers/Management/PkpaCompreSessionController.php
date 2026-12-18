<?php

namespace App\Http\Controllers\Management;

use App\Http\Controllers\Controller;
use App\Models\PkpaCompreExternalScore;
use App\Models\PkpaCompreSession;
use App\Services\PkpaCompreScheduleService;
use App\Support\PkpaComprePolicy;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PkpaCompreSessionController extends Controller
{
    public function index(Request $request, PkpaCompreScheduleService $schedule)
    {
        $programId = $request->integer('program_id');
        $sessions = PkpaCompreSession::with('externalScore.examinerLink', 'internalScores')
            ->when($programId, fn ($q) => $q->whereHas('enrollment', fn ($q) => $q->where('pkpa_program_id', $programId)))
            ->orderBy('starts_at')->paginate(20)->withQueryString();
        $external = PkpaCompreExternalScore::whereHas('examinerLink', fn ($q) => $q->whereNull('revoked_at')
            ->where('expires_at', '>', now())->when($programId, fn ($q) => $q->where('pkpa_program_id', $programId)))
            ->whereDoesntHave('linkedSession')->with('examinerLink')->orderBy('student_name_snapshot')->get();

        return view('management.pkpa-compre.sessions', [
            'sessions' => $sessions, 'externalScores' => $external,
            'assessors' => $schedule->assessors()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, PkpaCompreScheduleService $schedule)
    {
        $rules = [
            'external_score_id' => ['required', 'integer', 'min:1'],
            'external_domain' => ['required', Rule::in(array_keys(PkpaComprePolicy::DOMAINS))],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'room_number' => ['nullable', 'alpha_dash:ascii', 'max:20'],
            'internal_one' => ['required', 'integer', 'different:internal_two,chair'],
            'internal_two' => ['required', 'integer', 'different:chair'],
            'chair' => ['required', 'integer'],
        ];
        foreach (array_keys(PkpaComprePolicy::CHECKS) as $check) {
            $rules['checks.'.$check] = ['accepted'];
        }
        $session = $schedule->schedule($request->validate($rules), $request->user());

        return redirect()->route('management.pkpa-compre.sessions.show', $session)->with('status', 'Jadwal dan panel sidang tersimpan.');
    }

    public function show(PkpaCompreSession $session)
    {
        $session->load('externalScore.examinerLink', 'internalScores.events');

        return view('management.pkpa-compre.session', ['session' => $session, 'summary' => PkpaComprePolicy::summary($session)]);
    }

    public function invitation(PkpaCompreSession $session)
    {
        return view('management.pkpa-compre.invitation', ['session' => $session->load('externalScore.examinerLink', 'internalScores')]);
    }
}
