<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Support\Audit;
use Illuminate\Http\Request;

class ExportController extends Controller
{
    public function students(Request $request)
    {
        $school = $this->school();
        $query = $school->students()->with(['currentEnrolment.schoolClass', 'currentEnrolment.arm'])->withCount('activeGuardianLinks');
        $status = $request->input('status', 'active');
        if ($status !== 'all') {
            $query->where('status', $status);
        }
        foreach (preg_split('/\s+/', trim((string) $request->input('q')), -1, PREG_SPLIT_NO_EMPTY) as $term) {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(fn ($w) => $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhere('admission_number', 'like', $like)->orWhere('phone', 'like', $like));
        }
        if ($request->filled('class_id')) {
            $query->whereHas('currentEnrolment', fn ($q) => $q->where('class_id', (int) $request->input('class_id')));
        }
        if ($request->filled('arm_id')) {
            $query->whereHas('currentEnrolment', fn ($q) => $q->where('class_arm_id', (int) $request->input('arm_id')));
        }
        if ($request->filled('gender')) {
            $query->where('gender', $request->input('gender'));
        }
        if ($request->boolean('no_guardian')) {
            $query->whereDoesntHave('activeGuardianLinks');
        }
        $headers = ['Admission number', 'First name', 'Middle name', 'Last name', 'Gender', 'Date of birth', 'Class', 'Arm', 'Status', 'Phone', 'Email', 'Active guardians'];
        Audit::log('export.students', null, 'Student list exported', ['filters' => $request->only(['q', 'class_id', 'arm_id', 'status', 'gender', 'no_guardian'])]);

        return $this->csv('students-'.now()->format('Ymd').'.csv', $headers, function ($out) use ($query) {
            $query->orderBy('last_name')->orderBy('first_name')->chunk(500, function ($chunk) use ($out) {
                foreach ($chunk as $s) {
                    fputcsv($out, array_map([ImportController::class, 'safe'], [
                        $s->admission_number, $s->first_name, $s->middle_name, $s->last_name, $s->gender, $s->date_of_birth?->toDateString(),
                        $s->currentEnrolment?->schoolClass?->name, $s->currentEnrolment?->arm?->name, $s->status, $s->phone, $s->email, $s->active_guardian_links_count,
                    ]));
                }
            });
        });
    }

    public function guardians()
    {
        $school = $this->school();
        Audit::log('export.guardians', null, 'Guardian list exported');

        return $this->csv('guardians-'.now()->format('Ymd').'.csv', ['First name', 'Last name', 'Phone', 'Email', 'Occupation', 'Linked students', 'Student admission numbers'], function ($out) use ($school) {
            $school->guardians()->with(['activeLinks.student'])->orderBy('last_name')->chunk(500, function ($chunk) use ($out) {
                foreach ($chunk as $g) {
                    fputcsv($out, array_map([ImportController::class, 'safe'], [
                        $g->first_name, $g->last_name, $g->phone, $g->email, $g->occupation, $g->activeLinks->count(), $g->activeLinks->pluck('student.admission_number')->implode('; '),
                    ]));
                }
            });
        });
    }

    public function staff(Request $request)
    {
        $school = $this->school();
        $query = $school->staff()->with(['currentEmployment.department', 'currentEmployment.category']);
        $status = $request->input('status', 'active');
        if ($status !== 'all') {
            $query->whereHas('currentEmployment', fn ($q) => $q->where('status', $status));
        }
        foreach (preg_split('/\s+/', trim((string) $request->input('q')), -1, PREG_SPLIT_NO_EMPTY) as $term) {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(fn ($w) => $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhere('staff_number', 'like', $like));
        }
        if ($request->filled('department_id')) {
            $query->whereHas('currentEmployment', fn ($q) => $q->where('department_id', (int) $request->input('department_id')));
        }
        Audit::log('export.staff', null, 'Staff list exported');

        return $this->csv('staff-'.now()->format('Ymd').'.csv', ['Staff number', 'Title', 'First name', 'Last name', 'Gender', 'Job title', 'Department', 'Category', 'Employment status', 'Phone', 'Email'], function ($out) use ($query) {
            $query->orderBy('last_name')->chunk(500, function ($chunk) use ($out) {
                foreach ($chunk as $s) {
                    $e = $s->currentEmployment;
                    fputcsv($out, array_map([ImportController::class, 'safe'], [
                        $s->staff_number, $s->title, $s->first_name, $s->last_name, $s->gender, $e?->job_title, $e?->department?->name, $e?->category?->name, $e?->status, $s->phone, $s->email,
                    ]));
                }
            });
        });
    }

    private function csv(string $name, array $headers, callable $rows)
    {
        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers);
            $rows($out);
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
