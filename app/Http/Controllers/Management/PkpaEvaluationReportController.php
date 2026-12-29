<?php

namespace App\Http\Controllers\Management;

use App\Exports\PkpaEvaluationExport;
use App\Http\Controllers\Controller;
use App\Models\PkpaProgram;
use App\Services\PkpaEvaluationReport;
use App\Services\PkpaPortfolioUploadReport;
use App\Support\SimplePdfReport;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class PkpaEvaluationReportController extends Controller
{
    public function __invoke(Request $request, PkpaEvaluationReport $report, ?string $format = null)
    {
        $request->validate(['program_id' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:150'], 'view' => ['nullable', 'in:grades,pending']]);
        $programs = PkpaProgram::orderByDesc('is_active')->latest('id')->get(['id', 'code']);
        $program = $request->filled('program_id') ? $programs->find($request->integer('program_id')) : $programs->first();
        abort_if(! $program && ($format || $request->filled('program_id')), 404);
        $search = trim((string) $request->input('q'));
        $pending = $request->input('view') === 'pending';
        $rows = $pending ? app(\App\Services\PkpaPendingEvaluationReport::class)->rows($program, $search) : $report->rows($program, $search);
        $headers = ['Cache-Control' => 'private, no-store'];

        if ($format) {
            [$columns, $data] = $pending ? [\App\Services\PkpaPendingEvaluationReport::COLUMNS, $rows->all()] : $report->table($rows, $format === 'pdf');
            $file = ($pending ? 'proses-penilaian-belum-selesai-' : 'rekap-nilai-pkpa-').$program->id;
            if ($format === 'excel') {
                return Excel::download(new PkpaEvaluationExport($columns, $data), $file.'.xlsx', headers: $headers);
            }
            $pdf = SimplePdfReport::table(($pending ? 'Proses Penilaian Belum Selesai - ' : 'Rekap Nilai PKPA - ').$program->code, $pending ? [
                'Dicetak' => now()->format('d/m/Y H:i').' WIB',
                'Cakupan' => 'Penilaian wahana dan jadwal sidang yang sudah tercatat',
                'Jumlah' => $rows->count().' proses belum selesai',
            ] : [
                'Penilai' => 'PR: Preseptor, PD: Pembimbing Dalam',
                'Wahana' => 'APT: Apotek, PEM: Pemerintahan, RS: Rumah Sakit, IND: Industri',
                'Sidang' => 'Nilai per tahap setelah empat penilai mengirim nilai',
                'Keterangan' => 'Kosong: belum tersedia. Nilai tidak digabung.',
            ], $columns, $data, true);

            $disposition = $request->boolean('preview') ? 'inline' : 'attachment';

            return response($pdf, 200, $headers + ['Content-Type' => 'application/pdf', 'Content-Disposition' => $disposition.'; filename="'.$file.'.pdf"']);
        }

        return response()->view('management.pkpa-evaluation', compact('programs', 'program', 'search', 'rows', 'pending') + [
            'venues' => PkpaPortfolioUploadReport::WAHANA, 'sources' => PkpaEvaluationReport::SOURCES, 'stages' => PkpaEvaluationReport::STAGES,
        ], 200, $headers);
    }
}
