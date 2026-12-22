<?php

namespace App\Http\Controllers;

use App\Models\PkpaCompreIaDocument;
use App\Models\PkpaRotationReportVersion;
use App\Models\PkpaRotationRun;
use App\Services\PkpaAuditService;
use App\Services\PkpaRotationReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PkpaCompreIaController extends Controller
{
    public const MAX_FILE_KB = 10240;

    public function store(Request $request, int $run, PkpaAuditService $audit)
    {
        $run = PkpaRotationRun::query()->forCompreDocuments()->forStudent($request->user()->core_user_id)
            ->whereHas('enrollment', fn ($q) => $q->whereIn('status', ['active', 'completed']))->findOrFail($run);
        $request->validate(['ia_file' => ['required', 'file', 'mimes:pdf', 'max:'.self::MAX_FILE_KB]]);
        $file = $request->file('ia_file');
        $path = $file->storeAs('pkpa-compre/ia/'.$run->id, Str::uuid().'.pdf', 'local');
        if ($path === false) {
            throw ValidationException::withMessages(['ia_file' => 'IA belum tersimpan. Coba unggah ulang.']);
        }

        try {
            $document = $run->compreIa()->create([
                'original_filename' => pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME).'.pdf',
                'path' => $path,
                'uploaded_by' => $request->user()->id,
            ]);
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($path);

            throw $error;
        }
        $audit->record($request->user(), 'pkpa_compre_ia_uploaded', $document);

        return redirect(route('student.pkpa-exams.index').'#berkas-sidang')->with('status', 'Berkas IA tersimpan.');
    }

    public function studentDownload(Request $request, PkpaCompreIaDocument $document)
    {
        abort_unless($document->rotationRun()->forStudent($request->user()->core_user_id)->exists(), 404);

        return $this->managementDownload($document);
    }

    public function managementDownload(PkpaCompreIaDocument $document)
    {
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return Storage::disk('local')->download($document->path, $document->original_filename, ['X-Content-Type-Options' => 'nosniff']);
    }

    public function reportDownload(Request $request, PkpaRotationReportVersion $version, PkpaRotationReportService $reports)
    {
        return $reports->downloadVersion($version, $request->user());
    }
}
