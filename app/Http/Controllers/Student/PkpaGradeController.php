<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\PkpaGradeRelease;
use App\Models\PkpaRotationRun;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PkpaGradeController extends Controller
{
    public function index(Request $request): View
    {
        $runs = PkpaRotationRun::where('student_core_user_id', $request->user()->core_user_id)
            ->whereNotNull('student_core_user_id')->whereNull('cancelled_at')->whereNotIn('status', ['cancelled', 'superseded'])
            ->with(['practiceDomain', 'practiceDomainOption', 'practiceSite.practiceDomainOption'])
            ->orderBy('scheduled_start_date')->get();

        return view('student.pkpa-grades.index', [
            'runs' => $runs,
            'releases' => PkpaGradeRelease::with('gradeResult')
                ->where('status', 'released')
                ->whereHas('gradeResult', fn ($query) => $query->whereIn('pkpa_rotation_run_id', $runs->modelKeys())->where('result_status', 'released'))
                ->latest('released_at')
                ->get()->unique('gradeResult.pkpa_rotation_run_id')->keyBy('gradeResult.pkpa_rotation_run_id'),
        ]);
    }
}
