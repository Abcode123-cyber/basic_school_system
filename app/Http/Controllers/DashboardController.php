<?php

namespace App\Http\Controllers;

use App\Models\StaffEmployment;
use App\Models\Student;
use App\Models\StudentEnrolment;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke()
    {
        $school = $this->school();
        $user = auth()->user();
        $d = ['session' => $school->currentSession(), 'term' => $school->currentTerm()];

        if ($user->can('students.view')) {
            $d['studentCount'] = $school->students()->where('status', 'active')->count();
            $d['withoutGuardian'] = $school->students()->where('status', 'active')
                ->whereDoesntHave('activeGuardianLinks')->count();
            $d['byClass'] = StudentEnrolment::query()->where('student_enrolments.school_id', $school->id)
                ->whereNotNull('current_marker')
                ->join('classes', 'classes.id', '=', 'student_enrolments.class_id')
                ->join('students', 'students.id', '=', 'student_enrolments.student_id')
                ->where('students.status', 'active')
                ->groupBy('classes.id', 'classes.name', 'classes.sort_order')->orderBy('classes.sort_order')
                ->select('classes.name', DB::raw('count(*) as total'))->get();
        }
        if ($user->can('guardians.view')) {
            $d['guardianCount'] = $school->guardians()->count();
        }
        if ($user->can('staff.view')) {
            $d['staffCount'] = StaffEmployment::where('school_id', $school->id)->whereNotNull('current_marker')->where('status', 'active')->count();
        }
        if ($user->can('audit.view')) {
            $d['recent'] = $school->auditLogs()->with('actor')->latest('id')->limit(6)->get();
        }
        $d['setup'] = [
            ['Create an academic session and term', (bool) $d['session'], route('academics.index'), 'academics.manage'],
            ['Add classes and arms', $school->classes()->exists(), route('academics.index').'#classes', 'academics.manage'],
            ['Register or import students', $school->students()->exists(), route('students.index'), 'students.create'],
            ['Add staff records', $school->staff()->exists(), route('staff.index'), 'staff.manage'],
        ];

        return view('dashboard.index', $d);
    }
}
