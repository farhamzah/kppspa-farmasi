<?php

namespace App\Http\Controllers;

use App\Models\PkpaCompreIaDocument;
use App\Models\PkpaEnrollment;
use App\Services\PkpaAuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PkpaCompreIaDocumentController extends Controller
{
    private function authorizeEnrollment(Request $request, PkpaEnrollment $enrollment): void
    {
        $user = $request->user();
        $role = $request->session()->get('active_role');
        abort_unless(filled($user->core_user_id) && in_array($enrollment->status, ['active', 'completed'], true)
            && ((in_array($role, ['admin', 'koordinator_kp'], true) && $user->hasRole($role))
                || ($role === 'mahasiswa' && $user->hasRole('mahasiswa') && (string) $enrollment->core_user_id === (string) $user->core_user_id)
                || ($request->isMethod('GET') && $role === 'pembimbing_dalam' && $user->hasRole($role)
                    && $enrollment->currentPublishedAssignments()->forSupervisor('internal', $user->core_user_id)->exists())), 403);
    }

    public function store(Request $request, PkpaEnrollment $enrollment)
    {
        $this->authorizeEnrollment($request, $enrollment);
        $data = $request->validate(['ia_file' => ['required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:20480']]);
        $path = null;
        try {
            DB::transaction(function () use ($request, $enrollment, $data, &$path) {
                $enrollment = PkpaEnrollment::whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
                $this->authorizeEnrollment($request, $enrollment);
                $version = 1 + (int) PkpaCompreIaDocument::where('pkpa_enrollment_id', $enrollment->id)->max('version_number');
                $path = $data['ia_file']->store('pkpa/compre-ia/'.$enrollment->id, 'local');
                if (! $path) throw new \RuntimeException('Berkas IA gagal disimpan.');
                $document = PkpaCompreIaDocument::create([
                    'pkpa_enrollment_id' => $enrollment->id, 'version_number' => $version,
                    'disk' => 'local', 'path' => $path, 'file_size' => $data['ia_file']->getSize(),
                    'download_filename' => 'IA-Sidang-II-'.\Illuminate\Support\Str::slug($enrollment->student_name_snapshot).'-v'.$version.'.pdf',
                    'uploaded_by_core_user_id' => $request->user()->core_user_id,
                ]);
                app(PkpaAuditService::class)->record($request->user(), 'compre_ia_uploaded', $document, null,
                    $document->only('pkpa_enrollment_id', 'version_number', 'download_filename'));
            });
        } catch (\Throwable $exception) {
            if ($path) Storage::disk('local')->delete($path);
            throw $exception;
        }
        $session = \App\Models\PkpaCompreSession::where('pkpa_enrollment_id', $enrollment->id)->where('stage', 'II')->first();
        $url = $request->session()->get('active_role') === 'mahasiswa'
            ? route('student.pkpa-exams.index').'#berkas-sidang'
            : ($session ? route('management.pkpa-compre.sessions.show', $session) : route('management.pkpa-compre.sessions.index'));
        return redirect()->to($url)->with('status', 'IA Sidang II berhasil diunggah. Versi lama tetap tersimpan.');
    }

    public function show(Request $request, PkpaCompreIaDocument $document)
    {
        abort_unless($document->enrollment, 404);
        $this->authorizeEnrollment($request, $document->enrollment);
        abort_unless($document->available(), 404);
        return Storage::disk($document->disk)->response($document->path, $document->download_filename, [
            'Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ], $request->boolean('download') ? 'attachment' : 'inline');
    }
}
