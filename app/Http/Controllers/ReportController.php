<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    public function index()
    {
        $school = $this->school();
        $user = auth()->user();
        $d = [];

        if ($user->can('students.view')) {
            $d['byClass'] = DB::table('student_enrolments as e')->join('students as s', 's.id', '=', 'e.student_id')->join('classes as c', 'c.id', '=', 'e.class_id')
                ->leftJoin('class_arms as a', 'a.id', '=', 'e.class_arm_id')
                ->where('e.school_id', $school->id)->whereNotNull('e.current_marker')->where('s.status', 'active')
                ->groupBy('c.id', 'c.name', 'c.sort_order', 'a.id', 'a.name')->orderBy('c.sort_order')->orderBy('a.name')
                ->select('c.name as class', 'a.name as arm', DB::raw('count(*) as total'), DB::raw("sum(case when s.gender = 'Male' then 1 else 0 end) as males"), DB::raw("sum(case when s.gender = 'Female' then 1 else 0 end) as females"))->get();
            $d['byStatus'] = $school->students()->select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status');
            $d['unplaced'] = $school->students()->where('status', 'active')->whereDoesntHave('currentEnrolment')->count();
            $d['noGuardian'] = $school->students()->where('status', 'active')->whereDoesntHave('activeGuardianLinks')->count();
            $d['exceptions'] = DB::table('student_guardians')->where('school_id', $school->id)->where('status', 'active')->where('limit_exception', true)->count();
        }
        if ($user->can('staff.view')) {
            $d['byDepartment'] = DB::table('staff_employments as e')->leftJoin('departments as d', 'd.id', '=', 'e.department_id')
                ->where('e.school_id', $school->id)->whereNotNull('e.current_marker')->where('e.status', 'active')
                ->groupBy('d.name')->select(DB::raw("coalesce(d.name, 'No department') as department"), DB::raw('count(*) as total'))->orderBy('department')->get();
            $d['staffByStatus'] = DB::table('staff_employments')->where('school_id', $school->id)->whereNotNull('current_marker')->groupBy('status')->select('status', DB::raw('count(*) as total'))->pluck('total', 'status');
        }

        return view('reports.index', $d);
    }
}
