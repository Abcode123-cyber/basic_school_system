<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CustomFieldValue;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Services\CustomFieldService;
use App\Services\EnrolmentService;
use App\Services\GuardianLinker;
use App\Services\StudentRegistrar;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class StudentController extends Controller
{
    public function __construct(protected CustomFieldService $custom) {}

    public function index(Request $request)
    {
        $school = $this->school();
        $query = $school->students()->with(['currentEnrolment.schoolClass', 'currentEnrolment.arm'])->withCount('activeGuardianLinks');

        $status = $request->input('status', 'active');
        if ($status !== 'all') {
            $query->where('status', $status);
        }
        foreach (preg_split('/\s+/', trim((string) $request->input('q')), -1, PREG_SPLIT_NO_EMPTY) as $term) {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(fn ($w) => $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhere('middle_name', 'like', $like)
                ->orWhere('admission_number', 'like', $like)->orWhere('phone', 'like', $like));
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
        if ($request->boolean('unplaced')) {
            $query->whereDoesntHave('currentEnrolment');
        }

        return view('students.index', [
            'students' => $query->orderBy('last_name')->orderBy('first_name')->paginate(20)->withQueryString(),
            'classes' => $school->classes()->orderBy('sort_order')->get(),
            'arms' => $school->arms()->with('schoolClass')->where('status', 'active')->get()->sortBy(fn ($a) => $a->schoolClass->sort_order.$a->name),
            'filtered' => $request->hasAny(['q', 'class_id', 'arm_id', 'gender', 'no_guardian', 'unplaced']) || ($status !== 'active'),
        ]);
    }

    public function create()
    {
        return view('students.form', $this->formData(new Student));
    }

    public function store(Request $request, StudentRegistrar $registrar, GuardianLinker $linker)
    {
        $school = $this->school();
        $fields = $this->custom->fields($school, 'student');
        $rules = StudentRegistrar::rules($school) + [
            'academic_session_id' => ['nullable', Rule::exists('academic_sessions', 'id')->where('school_id', $school->id)],
            'class_id' => ['nullable', 'required_with:academic_session_id', Rule::exists('classes', 'id')->where('school_id', $school->id)->where('status', 'active')],
            'class_arm_id' => ['nullable', Rule::exists('class_arms', 'id')->where('school_id', $school->id)],
            'g_first_name' => ['nullable', 'required_with:g_phone,g_relationship', 'string', 'max:100'],
            'g_last_name' => ['nullable', 'required_with:g_first_name', 'string', 'max:100'],
            'g_phone' => ['nullable', 'string', 'max:40'],
            'g_relationship' => ['nullable', 'required_with:g_first_name', Rule::in(StudentGuardian::RELATIONSHIPS)],
        ] + $this->custom->rules($fields);
        $data = $request->validate($rules, [], $this->custom->attributeNames($fields));

        $student = DB::transaction(function () use ($school, $data, $request, $registrar, $linker, $fields) {
            $placement = ! empty($data['class_id']) ? [
                'academic_session_id' => (int) (($data['academic_session_id'] ?? null) ?: $school->currentSession()?->id ?: 0),
                'class_id' => (int) $data['class_id'], 'class_arm_id' => ! empty($data['class_arm_id']) ? (int) $data['class_arm_id'] : null,
            ] : null;
            $student = $registrar->register($school, $data, $placement, $request->user());
            $this->custom->save($school, $student, $fields, $request);

            if (! empty($data['g_first_name'])) {
                $guardian = $school->guardians()->create([
                    'first_name' => $data['g_first_name'], 'last_name' => $data['g_last_name'], 'phone' => $data['g_phone'] ?? null,
                ]);
                $guardian->forceFill(['created_by' => $request->user()->id])->save();
                $linker->link($student, $guardian, ['relationship' => $data['g_relationship'], 'is_primary' => true], $request->user());
            }

            return $student;
        });

        return redirect()->route('students.show', $student->id)->with('status', "{$student->fullName()} was registered with admission number {$student->admission_number}.");
    }

    public function show(int $id)
    {
        $school = $this->school();
        $student = $school->students()->with([
            'enrolments.session', 'enrolments.schoolClass', 'enrolments.arm', 'currentEnrolment.schoolClass', 'currentEnrolment.arm', 'currentEnrolment.session',
        ])->findOrFail($id);
        $links = $student->guardianLinks()->with(['guardian', 'creator', 'exceptionGrantor'])->orderByRaw("status = 'active' desc")->orderByDesc('is_primary')->get();
        $limit = $school->guardianLimit();
        $activeCount = $links->where('status', 'active')->count();
        $user = auth()->user();

        return view('students.show', [
            'student' => $student, 'links' => $links, 'limit' => $limit, 'activeCount' => $activeCount,
            'atLimit' => $limit !== null && $activeCount >= $limit,
            'customSections' => $this->custom->display($school, $student),
            'classes' => $school->classes()->where('status', 'active')->with(['arms' => fn ($q) => $q->where('status', 'active')])->orderBy('sort_order')->get(),
            'sessions' => $school->sessions()->where('status', 'active')->orderByDesc('starts_on')->get(),
            'currentSession' => $school->currentSession(),
            'activity' => $user->can('audit.view') ? AuditLog::where('school_id', $school->id)->where('scope', 'school')->where('target_type', 'Student')->where('target_id', $student->id)->with('actor')->latest('id')->limit(30)->get() : collect(),
            'canExceed' => $user->can('guardians.exceed_limit'),
            'relationships' => StudentGuardian::RELATIONSHIPS,
        ]);
    }

    public function edit(int $id)
    {
        $student = $this->school()->students()->findOrFail($id);

        return view('students.form', $this->formData($student));
    }

    public function update(Request $request, int $id)
    {
        $school = $this->school();
        $student = $school->students()->findOrFail($id);
        $fields = $this->custom->fields($school, 'student');
        $rules = StudentRegistrar::rules($school, $student, true);
        $rules = $rules + $this->custom->adjustForExisting($this->custom->rules($fields), $fields, $student);
        $data = $request->validate($rules, [], $this->custom->attributeNames($fields));

        DB::transaction(function () use ($school, $student, $data, $request, $fields) {
            $student->fill(collect($data)->only($student->getFillable())->all());
            $dirty = array_keys($student->getDirty());
            $student->save();
            $this->custom->save($school, $student, $fields, $request);
            if ($dirty) {
                Audit::log('student.updated', $student, "Student {$student->fullName()} updated", ['fields' => $dirty]);
            }
        });

        return redirect()->route('students.show', $student->id)->with('status', 'Student profile saved.');
    }

    public function status(Request $request, int $id, EnrolmentService $enrolments)
    {
        $school = $this->school();
        $student = $school->students()->findOrFail($id);
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(Student::STATUSES))],
            'reason' => ['required', 'string', 'max:190'],
        ]);
        $from = $student->status;
        DB::transaction(function () use ($student, $data, $enrolments) {
            $student->forceFill(['status' => $data['status']])->save();
            if (in_array($data['status'], ['graduated', 'withdrawn', 'transferred_out'], true)) {
                $enrolments->endCurrent($student);
            }
        });
        Audit::log('student.status_changed', $student, "{$student->fullName()} status: {$from} → {$student->status}", ['from' => $from, 'to' => $student->status, 'reason' => $data['reason']]);

        return redirect()->route('students.show', $student->id)->with('status', 'Status changed to '.Student::STATUSES[$student->status].'.');
    }

    /** Authorized download of a student's private custom-field file. */
    public function file(int $id, int $field)
    {
        $school = $this->school();
        $student = $school->students()->findOrFail($id);
        $value = CustomFieldValue::where('school_id', $school->id)->where('student_id', $student->id)->where('custom_field_id', $field)->firstOrFail();
        abort_unless($value->value_text && str_starts_with($value->value_text, "schools/{$school->id}/") && Storage::disk('local')->exists($value->value_text), 404);

        return Storage::disk('local')->download($value->value_text, $value->file_name);
    }

    private function formData(Student $student): array
    {
        $school = $this->school();

        return [
            'student' => $student,
            'classes' => $school->classes()->where('status', 'active')->with(['arms' => fn ($q) => $q->where('status', 'active')])->orderBy('sort_order')->get(),
            'sessions' => $school->sessions()->where('status', 'active')->orderByDesc('starts_on')->get(),
            'currentSession' => $school->currentSession(),
            'sections' => $this->custom->sections($school, 'student'),
            'values' => $student->exists ? $this->custom->valuesFor($student) : collect(),
            'relationships' => StudentGuardian::RELATIONSHIPS,
        ];
    }
}
