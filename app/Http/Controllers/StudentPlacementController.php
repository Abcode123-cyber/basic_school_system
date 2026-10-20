<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\StudentEnrolment;
use App\Services\EnrolmentService;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StudentPlacementController extends Controller
{
    /** Promotion wizard: choose source and destination, preview the result per student, then confirm. */
    public function promoteForm(Request $request)
    {
        $school = $this->school();
        $classes = $school->classes()->where('status', 'active')->with(['arms' => fn ($q) => $q->where('status', 'active')])->orderBy('sort_order')->get();
        $sessions = $school->sessions()->where('status', 'active')->orderByDesc('starts_on')->get();
        $data = ['classes' => $classes, 'sessions' => $sessions, 'rows' => null, 'input' => $request->all()];

        if ($request->filled('from_class')) {
            $request->validate([
                'from_class' => ['required', Rule::exists('classes', 'id')->where('school_id', $school->id)],
                'mode' => ['required', Rule::in(['promote', 'repeat', 'graduate'])],
                'to_session' => ['required_unless:mode,graduate', 'nullable', Rule::exists('academic_sessions', 'id')->where('school_id', $school->id)],
                'to_class' => ['required_if:mode,promote', 'nullable', Rule::exists('classes', 'id')->where('school_id', $school->id)],
                'arm_mode' => ['nullable', Rule::in(['same', 'none', 'specific'])],
                'to_arm' => ['required_if:arm_mode,specific', 'nullable', 'integer'],
            ]);
            $mode = $request->input('mode');
            $toClass = $mode === 'repeat' ? (int) $request->input('from_class') : (int) $request->input('to_class');
            $students = $school->students()->where('status', 'active')
                ->whereHas('currentEnrolment', function ($q) use ($request) {
                    $q->where('class_id', (int) $request->input('from_class'));
                    if ($request->filled('from_arm')) {
                        $q->where('class_arm_id', (int) $request->input('from_arm'));
                    }
                })->with(['currentEnrolment.arm'])->orderBy('last_name')->orderBy('first_name')->get();
            $destArms = $toClass ? $school->arms()->where('class_id', $toClass)->where('status', 'active')->get() : collect();
            $data['rows'] = $students->map(function ($s) use ($mode, $request, $destArms) {
                $arm = null;
                if ($mode !== 'graduate') {
                    $arm = match ($request->input('arm_mode', 'same')) {
                        'specific' => $destArms->firstWhere('id', (int) $request->input('to_arm')),
                        'same' => $destArms->firstWhere('name', $s->currentEnrolment->arm?->name),
                        default => null,
                    };
                }

                return ['student' => $s, 'from' => $s->currentEnrolment, 'arm' => $arm, 'armMissing' => $mode !== 'graduate' && $request->input('arm_mode', 'same') === 'same' && $s->currentEnrolment->arm && ! $arm];
            });
            $data['toClassModel'] = $toClass ? $classes->firstWhere('id', $toClass) : null;
            $data['fromClassModel'] = $classes->firstWhere('id', (int) $request->input('from_class'));
            $data['toSessionModel'] = $request->filled('to_session') ? $sessions->firstWhere('id', (int) $request->input('to_session')) : null;
        }

        return view('students.promote', $data);
    }

    public function promote(Request $request, EnrolmentService $enrolments)
    {
        $school = $this->school();
        $data = $request->validate([
            'from_class' => ['required', 'integer'],
            'mode' => ['required', Rule::in(['promote', 'repeat', 'graduate'])],
            'to_session' => ['required_unless:mode,graduate', 'nullable', 'integer'],
            'to_class' => ['required_if:mode,promote', 'nullable', 'integer'],
            'arm_mode' => ['nullable', Rule::in(['same', 'none', 'specific'])],
            'to_arm' => ['required_if:arm_mode,specific', 'nullable', 'integer'],
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['integer'],
        ], ['student_ids.required' => 'Select at least one student to move.']);

        $mode = $data['mode'];
        $toClass = $mode === 'repeat' ? (int) $data['from_class'] : ($mode === 'promote' ? (int) $data['to_class'] : null);
        if ($mode !== 'graduate') {
            $enrolments->resolve($school, (int) $data['to_session'], $toClass, ($data['arm_mode'] ?? 'same') === 'specific' ? (int) $data['to_arm'] : null);
        }
        abort_unless($school->classes()->whereKey($data['from_class'])->exists(), 404);

        $count = $enrolments->promote($school, array_map('intval', $data['student_ids']), (int) $data['from_class'], $mode,
            isset($data['to_session']) ? (int) $data['to_session'] : null, $toClass, $data['arm_mode'] ?? 'same',
            ($data['arm_mode'] ?? '') === 'specific' ? (int) $data['to_arm'] : null, $request->user());
        Audit::log('student.bulk_'.$mode, null, "{$count} students: {$mode}", ['count' => $count, 'from_class_id' => (int) $data['from_class'], 'to_class_id' => $toClass, 'session_id' => $data['to_session'] ?? null]);

        return redirect()->route('students.index')->with('status', "{$count} students were ".match ($mode) {
            'graduate' => 'graduated', 'repeat' => 'moved to repeat the class', default => 'promoted'
        }.'.');
    }

    public function transfer(Request $request, int $id, EnrolmentService $enrolments)
    {
        $school = $this->school();
        $student = $school->students()->findOrFail($id);
        abort_if($student->status !== 'active', 422, 'Only active students can be placed in a class.');
        $data = $request->validate([
            'academic_session_id' => ['required', 'integer'],
            'class_id' => ['required', 'integer'],
            'class_arm_id' => ['nullable', 'integer'],
            'reason' => ['required', 'string', 'max:190'],
        ]);
        $from = StudentEnrolment::where('student_id', $student->id)->whereNotNull('current_marker')->with(['schoolClass', 'arm'])->first();
        $e = $enrolments->place($school, $student, (int) $data['academic_session_id'], (int) $data['class_id'], $data['class_arm_id'] ? (int) $data['class_arm_id'] : null, 'transfer', $request->user(), $data['reason']);
        $e->load(['schoolClass', 'arm']);
        Audit::log('student.transferred', $student, "{$student->fullName()} moved to {$e->placement()}", ['from' => $from?->placement(), 'to' => $e->placement(), 'reason' => $data['reason']]);

        return redirect()->to(route('students.show', $student->id).'#history')->with('status', "{$student->first_name} is now in {$e->placement()}.");
    }
}
