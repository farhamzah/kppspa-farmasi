<?php

namespace App\Http\Controllers\Management;

use App\Http\Controllers\Controller;
use App\Models\PkpaCompreInvitationDraft;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PkpaCompreInvitationDraftController extends Controller
{
    public function index(Request $request): Response
    {
        $programs = \App\Models\PkpaProgram::orderByDesc('id')->get();
        $programId = $request->integer('program_id') ?: $programs->first()?->id;
        $search = trim($request->validate(['q' => ['nullable', 'string', 'max:150']])['q'] ?? '');
        $drafts = PkpaCompreInvitationDraft::query()->when($programId, fn ($q) => $q->where('pkpa_program_id', $programId))
            ->when($search !== '', fn ($q) => $q->where('recipient_name', 'like', '%'.$search.'%'))
            ->orderBy('recipient_name')->paginate(20)->withQueryString();

        return response()->view('management.pkpa-compre.external-invitations', compact('drafts', 'programId', 'search', 'programs'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(PkpaCompreInvitationDraft $draft): Response
    {
        $sessions = \App\Models\PkpaCompreSession::whereIn('id', collect($draft->schedule_snapshot['sessions'])->pluck('id')->filter())
            ->whereHas('enrollment', fn ($q) => $q->where('pkpa_program_id', $draft->pkpa_program_id))
            ->with('externalScore.examinerLink')->get();
        $sessionStates = $sessions->mapWithKeys(fn ($session) => [$session->id => data_get($session->eligibility_snapshot, 'verified_at') ? 'Jadwal tampil' : 'Draf - belum diajukan']);
        $assessmentLinks = $sessions->filter(fn ($session) => $session->stage === ($draft->schedule_snapshot['stage'] ?? 'I'))
            ->map(fn ($session) => $session->externalScore?->examinerLink)->filter()->unique('id')
            ->filter(fn ($link) => (int) $link->pkpa_program_id === (int) $draft->pkpa_program_id
                && $link->examiner_name === $draft->recipient_name
                && $link->institution === ($draft->schedule_snapshot['institution'] ?? null)
                && $link->shareUrl() !== null)->values();

        return response()->view('management.pkpa-compre.external-invitation-print', ['draft' => $draft, 'sessionStates' => $sessionStates, 'assessmentLinks' => $assessmentLinks])
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function store(Request $request, \App\Services\PkpaCompreInvitationDraftService $service)
    {
        $data = $request->validate(['program_id' => ['required', 'integer', 'exists:pkpa_programs,id']]);
        $count = $service->fromSchedules((int) $data['program_id'], $request->user());

        return redirect()->route('management.pkpa-compre.invitation-drafts.index', ['program_id' => $data['program_id']])
            ->with('status', $count.' draf baru dibuat. Draf lama tidak ditimpa. Tidak ada surat atau tautan yang dikirim.');
    }
}
