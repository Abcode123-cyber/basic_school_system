<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CustomFieldValue;
use App\Models\StaffProfile;
use App\Services\CustomFieldService;
use App\Support\Audit;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StaffController extends Controller
{
    public function __construct(protected CustomFieldService $custom) {}

    public function index(Request $request)
    {
        $school = $this->school();
        $query = $school->staff()->with(['currentEmployment.department', 'currentEmployment.category']);

        $status = $request->input('status', 'active');
        if ($status !== 'all') {
            $query->whereHas('currentEmployment', fn ($q) => $q->where('status', $status));
        }
        foreach (preg_split('/\s+/', trim((string) $request->input('q')), -1, PREG_SPLIT_NO_EMPTY) as $term) {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(fn ($w) => $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhere('staff_number', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('email', 'like', $like));
        }
        if ($request->filled('department_id')) {
            $query->whereHas('currentEmployment', fn ($q) => $q->where('department_id', (int) $request->input('department_id')));
        }
        if ($request->filled('category_id')) {
            $query->whereHas('currentEmployment', fn ($q) => $q->where('staff_category_id', (int) $request->input('category_id')));
        }

        return view('staff.index', [
            'staff' => $query->orderBy('last_name')->orderBy('first_name')->paginate(20)->withQueryString(),
            'departments' => $school->departments()->orderBy('name')->get(),
            'categories' => $school->staffCategories()->orderBy('name')->get(),
            'filtered' => $request->hasAny(['q', 'department_id', 'category_id']) || $status !== 'active',
        ]);
    }

    public function create()
    {
        return view('staff.form', $this->formData(new StaffProfile));
    }

    private function coreRules(?StaffProfile $ignore = null): array
    {
        $school = $this->school();

        return [
            'staff_number' => ['nullable', 'string', 'max:50', Rule::unique('staff_profiles')->where('school_id', $school->id)->ignore($ignore?->id)],
            'title' => ['nullable', 'string', 'max:20'],
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'gender' => ['nullable', Rule::in(['Male', 'Female'])],
            'date_of_birth' => ['nullable', 'date', 'before:today', 'after:1930-01-01'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
            'address' => ['nullable', 'string', 'max:190'],
            'state_of_origin' => ['nullable', 'string', 'max:100'],
            'marital_status' => ['nullable', Rule::in(['Single', 'Married', 'Divorced', 'Widowed'])],
            'next_of_kin_name' => ['nullable', 'string', 'max:190'],
            'next_of_kin_phone' => ['nullable', 'string', 'max:40'],
        ];
    }

    public function store(Request $request)
    {
        $school = $this->school();
        $fields = $this->custom->fields($school, 'staff');
        $data = $request->validate($this->coreRules() + StaffRecordsController::employmentRules($school) + $this->custom->rules($fields), [], $this->custom->attributeNames($fields));

        $staff = DB::transaction(function () use ($school, $data, $request, $fields) {
            $staff = new StaffProfile(collect($data)->only((new StaffProfile)->getFillable())->except('staff_number')->all());
            $staff->school_id = $school->id;
            $staff->created_by = $request->user()->id;
            $staff->staff_number = filled($data['staff_number'] ?? null) ? trim($data['staff_number']) : $this->nextStaffNumber();
            try {
                $staff->save();
            } catch (QueryException $e) {
                throw ValidationException::withMessages(['staff_number' => 'That staff number is already used in this school.']);
            }
            StaffRecordsController::openEmployment($school, $staff, $data, $request->user());
            $this->custom->save($school, $staff, $fields, $request);
            Audit::log('staff.created', $staff, "Staff {$staff->fullName()} ({$staff->staff_number}) added");

            return $staff;
        });

        return redirect()->route('staff.show', $staff->id)->with('status', "{$staff->fullName()} was added with staff number {$staff->staff_number}.");
    }

    public function show(int $id)
    {
        $school = $this->school();
        $staff = $school->staff()->with([
            'currentEmployment.department', 'currentEmployment.category', 'employments.department', 'employments.category',
            'qualifications', 'documents.uploader', 'membership.user',
            'classAssignments.session', 'classAssignments.schoolClass', 'classAssignments.arm',
            'subjectAssignments.subject', 'subjectAssignments.session', 'subjectAssignments.schoolClass',
        ])->findOrFail($id);
        $user = auth()->user();

        return view('staff.show', [
            'staff' => $staff, 'cur' => $staff->currentEmployment,
            'customSections' => $this->custom->display($school, $staff),
            'departments' => $school->departments()->where('status', 'active')->orderBy('name')->get(),
            'categories' => $school->staffCategories()->where('status', 'active')->orderBy('name')->get(),
            'classes' => $school->classes()->where('status', 'active')->with(['arms' => fn ($q) => $q->where('status', 'active')])->orderBy('sort_order')->get(),
            'subjects' => $school->subjects()->where('status', 'active')->orderBy('name')->get(),
            'sessions' => $school->sessions()->where('status', 'active')->orderByDesc('starts_on')->get(),
            'currentSession' => $school->currentSession(),
            'canDocs' => $user->can('staff.documents'), 'canManage' => $user->can('staff.manage'),
            'activity' => $user->can('audit.view') ? AuditLog::where('school_id', $school->id)->where('scope', 'school')->where('target_type', 'StaffProfile')->where('target_id', $staff->id)->with('actor')->latest('id')->limit(30)->get() : collect(),
        ]);
    }

    public function edit(int $id)
    {
        return view('staff.form', $this->formData($this->school()->staff()->with('membership.user')->findOrFail($id)));
    }

    public function update(Request $request, int $id)
    {
        $school = $this->school();
        $staff = $school->staff()->findOrFail($id);
        $fields = $this->custom->fields($school, 'staff');
        $rules = $this->coreRules($staff);
        $rules['staff_number'] = ['required'] + array_slice($rules['staff_number'], 1);
        $rules['membership_id'] = ['nullable', 'integer'];
        $data = $request->validate($rules + $this->custom->adjustForExisting($this->custom->rules($fields), $fields, $staff), [], $this->custom->attributeNames($fields));

        DB::transaction(function () use ($school, $staff, $data, $request, $fields) {
            $staff->fill(collect($data)->only($staff->getFillable())->all());
            $dirty = array_keys($staff->getDirty());

            if ($request->user()->can('access.manage') && $request->has('membership_id')) {
                $mid = $data['membership_id'] ?? null;
                if ($mid) {
                    $membership = $school->memberships()->where('status', '!=', 'removed')->find($mid);
                    $taken = $school->staff()->where('membership_id', $mid)->where('id', '!=', $staff->id)->exists();
                    if (! $membership || $taken) {
                        throw ValidationException::withMessages(['membership_id' => 'Choose a login from this school that is not already linked to another staff record.']);
                    }
                }
                if ($staff->membership_id !== ($mid ? (int) $mid : null)) {
                    $staff->membership_id = $mid ? (int) $mid : null;
                    $dirty[] = 'membership_id';
                }
            }
            $staff->save();
            $this->custom->save($school, $staff, $fields, $request);
            if ($dirty) {
                Audit::log('staff.updated', $staff, "Staff {$staff->fullName()} updated", ['fields' => $dirty]);
            }
        });

        return redirect()->route('staff.show', $staff->id)->with('status', 'Staff profile saved.');
    }

    public function file(int $id, int $field)
    {
        $school = $this->school();
        $staff = $school->staff()->findOrFail($id);
        abort_unless(auth()->user()->can('staff.documents'), 403);
        $value = CustomFieldValue::where('school_id', $school->id)->where('staff_profile_id', $staff->id)->where('custom_field_id', $field)->firstOrFail();
        abort_unless($value->value_text && str_starts_with($value->value_text, "schools/{$school->id}/") && Storage::disk('local')->exists($value->value_text), 404);

        return Storage::disk('local')->download($value->value_text, $value->file_name);
    }

    private function formData(StaffProfile $staff): array
    {
        $school = $this->school();
        $members = auth()->user()->can('access.manage')
            ? $school->memberships()->where('status', '!=', 'removed')->with('user')->get()->mapWithKeys(fn ($m) => [$m->id => $m->user->name.' ('.$m->user->email.')'])->all()
            : [];

        return [
            'staff' => $staff,
            'departments' => $school->departments()->where('status', 'active')->orderBy('name')->get(),
            'categories' => $school->staffCategories()->where('status', 'active')->orderBy('name')->get(),
            'sections' => $this->custom->sections($school, 'staff'),
            'values' => $staff->exists ? $this->custom->valuesFor($staff) : collect(),
            'members' => $members,
        ];
    }

    private function nextStaffNumber(): string
    {
        $school = $this->school();
        $stem = 'STF/'.now()->format('y').'/';
        $max = StaffProfile::where('school_id', $school->id)->where('staff_number', 'like', $stem.'%')->pluck('staff_number')->map(fn ($n) => (int) substr($n, strlen($stem)))->max() ?? 0;

        return $stem.str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }
}
