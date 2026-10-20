<?php

namespace App\Http\Controllers;

use App\Models\Guardian;
use App\Models\StudentGuardian;
use App\Services\GuardianLinker;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StudentGuardianController extends Controller
{
    public function store(Request $request, int $id, GuardianLinker $linker)
    {
        $school = $this->school();
        $student = $school->students()->findOrFail($id);
        $new = $request->input('mode') === 'new';

        $rules = [
            'mode' => ['required', Rule::in(['existing', 'new'])],
            'relationship' => ['required', Rule::in(StudentGuardian::RELATIONSHIPS)],
            'is_primary' => ['nullable', 'boolean'], 'is_emergency_contact' => ['nullable', 'boolean'], 'can_collect_student' => ['nullable', 'boolean'],
            'exception_reason' => ['nullable', 'string', 'max:190'],
        ];
        $rules += $new
            ? GuardianController::rules()
            : ['guardian_id' => ['required', 'integer']];
        $data = $request->validate($rules);

        if ($new) {
            $dupes = Guardian::duplicatesFor($school->id, $data['phone'] ?? null, $data['email'] ?? null);
            if ($dupes->isNotEmpty() && ! $request->boolean('confirm_duplicate')) {
                return back()->withInput()->with('duplicates', $dupes->map(fn ($g) => ['id' => $g->id, 'name' => $g->fullName(), 'phone' => $g->phone, 'email' => $g->email])->all())
                    ->with('open_guardian_form', true);
            }
        }

        $link = DB::transaction(function () use ($school, $student, $data, $new, $request, $linker) {
            if ($new) {
                $guardian = $school->guardians()->create(collect($data)->only((new Guardian)->getFillable())->all());
                $guardian->forceFill(['created_by' => $request->user()->id])->save();
                Audit::log('guardian.created', $guardian, "Guardian {$guardian->fullName()} created for {$student->fullName()}");
            } else {
                // Looked up through the school relationship: another school's guardian id simply does not exist here.
                $guardian = $school->guardians()->find($data['guardian_id']);
                if (! $guardian) {
                    throw ValidationException::withMessages(['guardian_id' => 'Select a guardian from this school.']);
                }
            }

            return $linker->link($student, $guardian, $data, $request->user(), $request->user()->can('guardians.exceed_limit'), $data['exception_reason'] ?? null);
        });

        return redirect()->to(route('students.show', $student->id).'#guardians')->with('status', "{$link->guardian->fullName()} was linked as {$link->relationship}.");
    }

    public function update(Request $request, int $id)
    {
        $link = $this->school()->guardianLinkQuery()->findOrFail($id);
        abort_if($link->status !== 'active', 422, 'This link is no longer active.');
        $data = $request->validate([
            'relationship' => ['required', Rule::in(StudentGuardian::RELATIONSHIPS)],
            'is_primary' => ['nullable', 'boolean'], 'is_emergency_contact' => ['nullable', 'boolean'], 'can_collect_student' => ['nullable', 'boolean'],
        ]);
        DB::transaction(function () use ($link, $data, $request) {
            if ($request->boolean('is_primary')) {
                StudentGuardian::where('student_id', $link->student_id)->where('id', '!=', $link->id)->update(['is_primary' => false]);
            }
            $link->forceFill([
                'relationship' => $data['relationship'], 'is_primary' => $request->boolean('is_primary') || $link->is_primary,
                'is_emergency_contact' => $request->boolean('is_emergency_contact'), 'can_collect_student' => $request->boolean('can_collect_student'),
            ])->save();
            Audit::log('guardian.link_updated', $link, 'Guardian link updated', ['student_id' => $link->student_id, 'guardian_id' => $link->guardian_id]);
        });

        return redirect()->to(route('students.show', $link->student_id).'#guardians')->with('status', 'Guardian link updated.');
    }

    public function deactivate(int $id, GuardianLinker $linker, Request $request)
    {
        $link = $this->school()->guardianLinkQuery()->with('guardian')->findOrFail($id);
        abort_if($link->status !== 'active', 422, 'This link is already inactive.');
        $linker->deactivate($link, $request->user());

        return redirect()->to(route('students.show', $link->student_id).'#guardians')->with('status', "{$link->guardian->fullName()} was unlinked. The record is kept for history.");
    }
}
