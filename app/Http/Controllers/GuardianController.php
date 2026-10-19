<?php

namespace App\Http\Controllers;

use App\Models\Guardian;
use App\Models\StudentGuardian;
use App\Services\GuardianLinker;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class GuardianController extends Controller
{
    public static function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:20'],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'gender' => ['nullable', Rule::in(['Male', 'Female'])],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+\s\-\(\)\.]{6,}$/'],
            'alt_phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+\s\-\(\)\.]{6,}$/'],
            'email' => ['nullable', 'email', 'max:190'],
            'occupation' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:190'],
        ];
    }

    public function index(Request $request)
    {
        $query = $this->school()->guardians()->withCount(['activeLinks']);
        foreach (preg_split('/\s+/', trim((string) $request->input('q')), -1, PREG_SPLIT_NO_EMPTY) as $term) {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(fn ($w) => $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('email', 'like', $like));
        }
        if ($request->boolean('unlinked')) {
            $query->whereDoesntHave('activeLinks');
        }

        return view('guardians.index', [
            'guardians' => $query->orderBy('last_name')->orderBy('first_name')->paginate(20)->withQueryString(),
            'filtered' => $request->hasAny(['q', 'unlinked']),
        ]);
    }

    public function create()
    {
        return view('guardians.form', ['guardian' => new Guardian]);
    }

    public function store(Request $request)
    {
        $school = $this->school();
        $data = $request->validate(self::rules());
        $dupes = Guardian::duplicatesFor($school->id, $data['phone'] ?? null, $data['email'] ?? null);
        if ($dupes->isNotEmpty() && ! $request->boolean('confirm_duplicate')) {
            return back()->withInput()->with('duplicates', $dupes->map(fn ($g) => ['id' => $g->id, 'name' => $g->fullName(), 'phone' => $g->phone, 'email' => $g->email])->all());
        }
        $guardian = $school->guardians()->create($data);
        $guardian->forceFill(['created_by' => $request->user()->id])->save();
        Audit::log('guardian.created', $guardian, "Guardian {$guardian->fullName()} created");

        return redirect()->route('guardians.show', $guardian->id)->with('status', 'Guardian saved. You can now link them to a student.');
    }

    public function show(int $id)
    {
        $guardian = $this->school()->guardians()->findOrFail($id);
        $links = $guardian->links()->with(['student.currentEnrolment.schoolClass', 'student.currentEnrolment.arm', 'creator'])->orderByRaw("status = 'active' desc")->get();

        return view('guardians.show', [
            'guardian' => $guardian, 'links' => $links, 'relationships' => StudentGuardian::RELATIONSHIPS,
            'canExceed' => auth()->user()->can('guardians.exceed_limit'), 'limit' => $this->school()->guardianLimit(),
        ]);
    }

    public function edit(int $id)
    {
        return view('guardians.form', ['guardian' => $this->school()->guardians()->findOrFail($id)]);
    }

    public function update(Request $request, int $id)
    {
        $guardian = $this->school()->guardians()->findOrFail($id);
        $guardian->update($request->validate(self::rules()));
        Audit::log('guardian.updated', $guardian, "Guardian {$guardian->fullName()} updated");

        return redirect()->route('guardians.show', $guardian->id)->with('status', 'Guardian saved.');
    }

    public function search(Request $request)
    {
        $q = trim((string) $request->input('q'));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }
        $query = $this->school()->guardians()->withCount('activeLinks');
        foreach (preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY) as $term) {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(fn ($w) => $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('email', 'like', $like));
        }

        return response()->json($query->orderBy('last_name')->limit(8)->get()->map(fn ($g) => [
            'id' => $g->id, 'name' => $g->fullName(), 'phone' => $g->phone, 'email' => $g->email, 'students' => $g->active_links_count,
        ]));
    }

    /** Link this guardian to another student, found by admission number within the school. */
    public function link(Request $request, int $id, GuardianLinker $linker)
    {
        $school = $this->school();
        $guardian = $school->guardians()->findOrFail($id);
        $data = $request->validate([
            'admission_number' => ['required', 'string', 'max:50'],
            'relationship' => ['required', Rule::in(StudentGuardian::RELATIONSHIPS)],
            'is_emergency_contact' => ['nullable', 'boolean'], 'can_collect_student' => ['nullable', 'boolean'], 'is_primary' => ['nullable', 'boolean'],
            'exception_reason' => ['nullable', 'string', 'max:190'],
        ]);
        $student = $school->students()->where('admission_number', trim($data['admission_number']))->first();
        if (! $student) {
            throw ValidationException::withMessages(['admission_number' => 'No student with that admission number was found in this school.']);
        }
        $linker->link($student, $guardian, $data, $request->user(), $request->user()->can('guardians.exceed_limit'), $data['exception_reason'] ?? null);

        return redirect()->route('guardians.show', $guardian->id)->with('status', "{$guardian->fullName()} is now linked to {$student->fullName()}.");
    }
}
