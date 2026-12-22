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
        $programId = $request->integer('program_id');
        $search = trim($request->validate(['q' => ['nullable', 'string', 'max:150']])['q'] ?? '');
        $drafts = PkpaCompreInvitationDraft::query()->when($programId, fn ($q) => $q->where('pkpa_program_id', $programId))
            ->when($search !== '', fn ($q) => $q->where('recipient_name', 'like', '%'.$search.'%'))
            ->orderBy('recipient_name')->paginate(20)->withQueryString();

        return response()->view('management.pkpa-compre.external-invitations', compact('drafts', 'programId', 'search'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(PkpaCompreInvitationDraft $draft): Response
    {
        return response()->view('management.pkpa-compre.external-invitation-print', ['draft' => $draft])
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
