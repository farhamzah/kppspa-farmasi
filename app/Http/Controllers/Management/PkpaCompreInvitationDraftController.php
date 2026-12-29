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
        $recipientType = $request->validate(['recipient_type' => ['nullable', 'in:internal,external']])['recipient_type'] ?? 'external';
        $drafts = PkpaCompreInvitationDraft::query()->when($programId, fn ($q) => $q->where('pkpa_program_id', $programId))
            ->when($recipientType === 'internal', fn ($q) => $q->where('schedule_snapshot->recipient_type', 'internal'),
                fn ($q) => $q->where(fn ($q) => $q->whereNull('schedule_snapshot->recipient_type')->orWhere('schedule_snapshot->recipient_type', 'external')))
            ->when($search !== '', fn ($q) => $q->where('recipient_name', 'like', '%'.$search.'%'))
            ->orderBy('recipient_name')->paginate(20)->withQueryString();

        return response()->view('management.pkpa-compre.external-invitations', compact('drafts', 'programId', 'search', 'programs', 'recipientType'))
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
        $data = $request->validate(['program_id' => ['required', 'integer', 'exists:pkpa_programs,id'], 'recipient_type' => ['nullable', 'in:internal,external']]);
        $recipientType = $data['recipient_type'] ?? 'external';
        $count = $recipientType === 'internal'
            ? $service->fromInternalSchedules((int) $data['program_id'], $request->user())
            : $service->fromSchedules((int) $data['program_id'], $request->user());

        return redirect()->route('management.pkpa-compre.invitation-drafts.index', ['program_id' => $data['program_id'], 'recipient_type' => $recipientType])
            ->with('status', $count.' draf baru dibuat. '.($recipientType === 'internal' ? 'Draf internal diperbarui dari jadwal tampil. Surat disahkan tidak diubah.' : 'Draf lama tidak ditimpa.').' Tidak ada surat atau tautan yang dikirim.');
    }

    public function authorizeLetter(Request $request, PkpaCompreInvitationDraft $draft)
    {
        $request->validate(['confirm' => ['accepted']]);
        \Illuminate\Support\Facades\DB::transaction(function () use ($draft, $request) {
            $letter = PkpaCompreInvitationDraft::whereKey($draft->id)->lockForUpdate()->firstOrFail();
            if ($letter->authorized_at) {
                return;
            }
            abort_unless(count($letter->schedule_snapshot['sessions'] ?? []) > 0, 422, 'Jadwal surat kosong.');
            if ($letter->isInternal()) {
                $ids = collect($letter->schedule_snapshot['sessions'])->pluck('id')->unique();
                $assigned = \App\Models\PkpaCompreExternalScore::where('assessor_user_id', $letter->schedule_snapshot['assessor_user_id'])
                    ->whereHas('compreSession', fn ($q) => $q->verified()->whereIn('id', $ids)
                        ->where('stage', $letter->schedule_snapshot['stage'])
                        ->whereHas('enrollment', fn ($q) => $q->where('pkpa_program_id', $letter->pkpa_program_id)))
                    ->with('compreSession')->get()->keyBy('compre_session_id');
                abort_unless($assigned->count() === $ids->count(), 422, 'Penugasan internal berubah. Perbarui draf dari jadwal sebelum mengesahkan.');
                foreach ($letter->schedule_snapshot['sessions'] as $row) {
                    $score = $assigned->get($row['id']);
                    $session = $score?->compreSession;
                    abort_unless($session && $row['date'] === $session->starts_at->format('Y-m-d')
                        && $row['start'] === $session->starts_at->format('H:i') && $row['end'] === $session->ends_at->format('H:i')
                        && $row['room'] === $session->roomLabel() && $row['student'] === $score->student_name_snapshot
                        && $row['role'] === ($score->panel_slot === 'chair' ? 'Ketua Sidang' : 'Penguji Internal'),
                        422, 'Jadwal internal berubah. Perbarui draf dari jadwal sebelum mengesahkan.');
                }
            }
            $letter->forceFill([
                'letter_number' => sprintf('%04d/UND-PKPA/FF-UBP/XII/2026', $letter->id),
                'issued_on' => '2026-12-22',
                'authorized_at' => now(),
                'authorized_by' => $request->user()->id,
                'verification_code' => (string) \Illuminate\Support\Str::uuid(),
                'authorization_snapshot' => [
                    'head_of_program' => 'apt. Andi Nurzakiah Amal, M.Farm.',
                    'dean' => 'Dr. apt. Anggun Hari Kusumawati, S.Farm., M.Si.',
                    'actor' => $request->user()->name,
                    'method' => 'Penerbitan langsung oleh pengelola Koordinator PKPA',
                ],
            ])->save();
        });

        return redirect()->route('management.pkpa-compre.invitation-drafts.show', $draft);
    }

    public function verifyLetter(string $code): Response
    {
        if (PkpaCompreInvitationDraft::whereNotNull('authorization_history->'.$code)->exists()) {
            return response('Pengesahan surat ini telah dibatalkan. Gunakan surat revisi terbaru dari pengelola PKPA.', 410)
                ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
        }
        $letter = PkpaCompreInvitationDraft::where('verification_code', $code)->whereNotNull('authorized_at')->firstOrFail();

        return response()->view('management.pkpa-compre.invitation-verification', compact('letter'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function authorizeSelected(Request $request)
    {
        $data = $request->validate([
            'program_id' => ['required', 'integer', 'exists:pkpa_programs,id'],
            'draft_ids' => ['required', 'array', 'min:1', 'max:100'],
            'draft_ids.*' => ['required', 'integer', 'distinct'],
            'confirm' => ['accepted'],
            'recipient_type' => ['nullable', 'in:internal,external'],
        ]);
        $count = \Illuminate\Support\Facades\DB::transaction(function () use ($data, $request) {
            $letters = PkpaCompreInvitationDraft::where('pkpa_program_id', $data['program_id'])
                ->whereIn('id', $data['draft_ids'])->orderBy('id')->lockForUpdate()->get();
            abort_unless($letters->count() === count($data['draft_ids']), 422, 'Pilihan surat tidak cocok dengan program.');
            $count = 0;
            foreach ($letters as $letter) {
                if (! $letter->authorized_at) {
                    $this->authorizeLetter($request, $letter);
                    $count++;
                }
            }

            return $count;
        });

        return redirect()->route('management.pkpa-compre.invitation-drafts.index', ['program_id' => $data['program_id'], 'recipient_type' => $data['recipient_type'] ?? 'external'])
            ->with('status', $count.' surat disahkan. Surat yang sudah disahkan tidak diubah. Tidak ada pesan yang dikirim.');
    }

    public function cancelAuthorization(Request $request, PkpaCompreInvitationDraft $draft)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000'], 'confirm' => ['accepted']]);
        \Illuminate\Support\Facades\DB::transaction(function () use ($draft, $request, $data) {
            $letter = PkpaCompreInvitationDraft::whereKey($draft->id)->lockForUpdate()->firstOrFail();
            if (! $letter->authorized_at) return;
            $history = $letter->authorization_history ?? [];
            $history[$letter->verification_code] = [
                'letter_number' => $letter->getRawOriginal('letter_number'), 'verification_code' => $letter->verification_code,
                'issued_on' => $letter->issued_on->toDateString(), 'authorized_at' => $letter->authorized_at->toIso8601String(),
                'authorized_by' => $letter->authorized_by, 'authorization_snapshot' => $letter->authorization_snapshot,
                'cancelled_at' => now()->toIso8601String(), 'cancelled_by' => $request->user()->id, 'reason' => $data['reason'],
            ];
            $letter->forceFill(['authorization_history' => $history, 'letter_number' => null, 'verification_code' => null,
                'issued_on' => null, 'authorized_at' => null, 'authorized_by' => null, 'authorization_snapshot' => null])->save();
        });

        return redirect()->route('management.pkpa-compre.invitation-drafts.show', $draft)
            ->with('status', 'Pengesahan dibatalkan. Periksa draf lalu sahkan kembali. QR surat lama tidak berlaku; tautan penilaian tetap berlaku.');
    }

    public function cancelSelected(Request $request)
    {
        $data = $request->validate([
            'program_id' => ['required', 'integer', 'exists:pkpa_programs,id'],
            'draft_ids' => ['required', 'array', 'min:1', 'max:100'],
            'draft_ids.*' => ['required', 'integer', 'distinct'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'], 'confirm' => ['accepted'],
            'recipient_type' => ['nullable', 'in:internal,external'],
        ]);
        $count = \Illuminate\Support\Facades\DB::transaction(function () use ($request, $data) {
            $letters = PkpaCompreInvitationDraft::where('pkpa_program_id', $data['program_id'])
                ->whereIn('id', $data['draft_ids'])->orderBy('id')->lockForUpdate()->get();
            abort_unless($letters->count() === count($data['draft_ids']), 422, 'Pilihan surat tidak cocok dengan program.');
            $count = 0;
            foreach ($letters as $letter) {
                if ($letter->authorized_at) {
                    $this->cancelAuthorization($request, $letter);
                    $count++;
                }
            }
            return $count;
        });
        return redirect()->route('management.pkpa-compre.invitation-drafts.index', ['program_id' => $data['program_id'], 'recipient_type' => $data['recipient_type'] ?? 'external'])
            ->with('status', $count.' pengesahan dibatalkan. Periksa draf lalu sahkan kembali. Jadwal, nilai, dan tautan penilaian tidak berubah.');
    }
}
