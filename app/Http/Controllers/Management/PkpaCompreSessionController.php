<?php

namespace App\Http\Controllers\Management;

use App\Http\Controllers\Controller;
use App\Models\PkpaCompreExternalScore;
use App\Models\PkpaCompreSession;
use App\Models\PkpaRotationReportVersion;
use App\Models\PkpaRotationRun;
use App\Services\PkpaCompreScheduleService;
use App\Services\PkpaRotationReportService;
use App\Support\PkpaComprePolicy;
use Illuminate\Http\Request;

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
        $rules = ['checks' => ['sometimes', 'array:'.implode(',', array_keys(PkpaComprePolicy::CHECKS))]];
        foreach (array_keys(PkpaComprePolicy::CHECKS) as $check) {
            $rules['checks.'.$check] = ['sometimes', 'accepted'];
        }
        $data = $request->validate($rules);
        $verified = $schedule->verifyEligibility($session, $data['checks'] ?? [], $request->user());

        return back()->with('status', $verified ? 'Semua syarat terverifikasi. Jadwal dan akses penilaian tampil.' : 'Hasil pemeriksaan tersimpan. Jadwal masih draf.');
    }

    public function show(PkpaCompreSession $session)
    {
        $session->load('externalScore.examinerLink', 'internalScores.events');

        $runs = PkpaRotationRun::query()->forCompreDocuments()->where('pkpa_enrollment_id', $session->pkpa_enrollment_id)
            ->with('practiceDomain', 'rotationReport.currentVersion')->orderBy('id')->get()->keyBy(fn ($run) => $run->compreVenueCode());

        return view('management.pkpa-compre.session', ['session' => $session, 'summary' => PkpaComprePolicy::summary($session), 'runs' => $runs]);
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
