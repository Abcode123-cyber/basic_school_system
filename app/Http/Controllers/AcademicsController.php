<?php

namespace App\Http\Controllers;

use App\Models\AcademicSession;
use App\Models\AcademicTerm;
use App\Support\Audit;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AcademicsController extends Controller
{
    public function index()
    {
        $school = $this->school();

        return view('academics.index', [
            'sessions' => $school->sessions()->with(['terms' => fn ($q) => $q->orderBy('starts_on')])->orderByDesc('starts_on')->get(),
            'levels' => $school->levels()->orderBy('sort_order')->orderBy('name')->get(),
            'classes' => $school->classes()->with(['level', 'arms'])->orderBy('sort_order')->orderBy('name')->get(),
            'subjects' => $school->subjects()->orderBy('name')->get(),
            'departments' => $school->departments()->orderBy('name')->get(),
            'categories' => $school->staffCategories()->orderBy('name')->get(),
        ]);
    }

    /* ---------- Sessions & terms ---------- */

    public function storeSession(Request $request)
    {
        $school = $this->school();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('academic_sessions')->where('school_id', $school->id)],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after:starts_on'],
        ]);
        $session = $school->sessions()->create($data);
        Audit::log('academics.session_created', $session, "Session {$session->name} created");

        return redirect()->to(route('academics.index').'#sessions')->with('status', "Session {$session->name} created.");
    }

    public function updateSession(Request $request, int $id)
    {
        $school = $this->school();
        $session = $school->sessions()->findOrFail($id);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('academic_sessions')->where('school_id', $school->id)->ignore($session->id)],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after:starts_on'],
            'status' => ['required', Rule::in(['active', 'archived'])],
        ]);
        if ($data['status'] === 'archived' && $session->isCurrent()) {
            throw ValidationException::withMessages(['status' => 'The current session cannot be archived. Make another session current first.']);
        }
        $session->update($data);
        Audit::log('academics.session_updated', $session, "Session {$session->name} updated");

        return redirect()->to(route('academics.index').'#sessions')->with('status', 'Session updated.');
    }

    public function makeSessionCurrent(int $id)
    {
        $school = $this->school();
        $session = $school->sessions()->findOrFail($id);
        abort_if($session->status !== 'active', 422, 'Archived sessions cannot be made current.');
        DB::transaction(function () use ($school, $session) {
            AcademicTerm::where('school_id', $school->id)->update(['current_marker' => null]);
            AcademicSession::where('school_id', $school->id)->update(['current_marker' => null]);
            $session->forceFill(['current_marker' => $school->id])->save();
        });
        Audit::log('academics.session_made_current', $session, "{$session->name} is now the current session");

        return redirect()->to(route('academics.index').'#sessions')->with('status', "{$session->name} is now the current session. Pick its current term next.");
    }

    public function storeTerm(Request $request, int $sessionId)
    {
        $school = $this->school();
        $session = $school->sessions()->findOrFail($sessionId);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('academic_terms')->where('academic_session_id', $session->id)],
            'starts_on' => ['required', 'date', 'after_or_equal:'.$session->starts_on->toDateString()],
            'ends_on' => ['required', 'date', 'after:starts_on', 'before_or_equal:'.$session->ends_on->toDateString()],
        ], [
            'starts_on.after_or_equal' => "The term must start on or after the session start ({$session->starts_on->format('d M Y')}).",
            'ends_on.before_or_equal' => "The term must end on or before the session end ({$session->ends_on->format('d M Y')}).",
        ]);
        $term = $school->terms()->create($data + ['academic_session_id' => $session->id]);
        Audit::log('academics.term_created', $term, "Term {$term->name} added to {$session->name}");

        return redirect()->to(route('academics.index').'#sessions')->with('status', "Term {$term->name} added.");
    }

    public function updateTerm(Request $request, int $id)
    {
        $school = $this->school();
        $term = $school->terms()->with('session')->findOrFail($id);
        $session = $term->session;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('academic_terms')->where('academic_session_id', $session->id)->ignore($term->id)],
            'starts_on' => ['required', 'date', 'after_or_equal:'.$session->starts_on->toDateString()],
            'ends_on' => ['required', 'date', 'after:starts_on', 'before_or_equal:'.$session->ends_on->toDateString()],
        ]);
        $term->update($data);
        Audit::log('academics.term_updated', $term, "Term {$term->name} updated");

        return redirect()->to(route('academics.index').'#sessions')->with('status', 'Term updated.');
    }

    public function makeTermCurrent(int $id)
    {
        $school = $this->school();
        $term = $school->terms()->findOrFail($id);
        DB::transaction(function () use ($school, $term) {
            AcademicTerm::where('school_id', $school->id)->update(['current_marker' => null]);
            AcademicSession::where('school_id', $school->id)->update(['current_marker' => null]);
            AcademicSession::where('school_id', $school->id)->where('id', $term->academic_session_id)->update(['current_marker' => $school->id, 'status' => 'active']);
            $term->forceFill(['current_marker' => $school->id])->save();
        });
        Audit::log('academics.term_made_current', $term, "{$term->name} is now the current term");

        return redirect()->to(route('academics.index').'#sessions')->with('status', "{$term->name} is now the current term.");
    }

    /* ---------- Levels, classes, arms ---------- */

    public function storeLevel(Request $request)
    {
        $school = $this->school();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('school_levels')->where('school_id', $school->id)],
            'sort_order' => ['nullable', 'integer', 'between:0,999'],
        ]);
        $level = $school->levels()->create(['sort_order' => 0] + $data);
        Audit::log('academics.level_created', $level, "Level {$level->name} created");

        return redirect()->to(route('academics.index').'#classes')->with('status', "Level {$level->name} created.");
    }

    public function updateLevel(Request $request, int $id)
    {
        $school = $this->school();
        $level = $school->levels()->findOrFail($id);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('school_levels')->where('school_id', $school->id)->ignore($level->id)],
            'sort_order' => ['nullable', 'integer', 'between:0,999'],
        ]);
        $level->update(['sort_order' => 0] + $data);

        return redirect()->to(route('academics.index').'#classes')->with('status', 'Level updated.');
    }

    public function storeClass(Request $request)
    {
        $school = $this->school();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('classes')->where('school_id', $school->id)],
            'school_level_id' => ['nullable', Rule::exists('school_levels', 'id')->where('school_id', $school->id)],
            'sort_order' => ['required', 'integer', 'between:0,999'],
        ]);
        $class = $school->classes()->create($data);
        Audit::log('academics.class_created', $class, "Class {$class->name} created");

        return redirect()->to(route('academics.index').'#classes')->with('status', "Class {$class->name} created. Add arms (e.g. A, B) below it.");
    }

    public function updateClass(Request $request, int $id)
    {
        $school = $this->school();
        $class = $school->classes()->findOrFail($id);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('classes')->where('school_id', $school->id)->ignore($class->id)],
            'school_level_id' => ['nullable', Rule::exists('school_levels', 'id')->where('school_id', $school->id)],
            'sort_order' => ['required', 'integer', 'between:0,999'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);
        $class->update($data);
        Audit::log('academics.class_updated', $class, "Class {$class->name} updated");

        return redirect()->to(route('academics.index').'#classes')->with('status', 'Class updated.');
    }

    public function storeArm(Request $request, int $classId)
    {
        $school = $this->school();
        $class = $school->classes()->findOrFail($classId);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40', Rule::unique('class_arms')->where('class_id', $class->id)],
        ]);
        $arm = $school->arms()->create($data + ['class_id' => $class->id]);
        Audit::log('academics.arm_created', $arm, "Arm {$arm->name} added to {$class->name}");

        return redirect()->to(route('academics.index').'#classes')->with('status', "Arm {$arm->name} added to {$class->name}.");
    }

    public function updateArm(Request $request, int $id)
    {
        $school = $this->school();
        $arm = $school->arms()->findOrFail($id);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40', Rule::unique('class_arms')->where('class_id', $arm->class_id)->ignore($arm->id)],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);
        $arm->update($data);

        return redirect()->to(route('academics.index').'#classes')->with('status', 'Arm updated.');
    }

    /* ---------- Subjects, departments, staff categories ---------- */

    public function storeSimple(Request $request, string $kind)
    {
        [$relation, $table, $label, $tab] = $this->simple($kind);
        $school = $this->school();
        $data = $request->validate($this->simpleRules($kind, $table, $school->id));
        $record = $school->{$relation}()->create($data);
        Audit::log("academics.{$kind}_created", $record, "{$label} {$record->name} created");

        return redirect()->to(route('academics.index').'#'.$tab)->with('status', "{$label} {$record->name} created.");
    }

    public function updateSimple(Request $request, string $kind, int $id)
    {
        [$relation, $table, $label, $tab] = $this->simple($kind);
        $school = $this->school();
        $record = $school->{$relation}()->findOrFail($id);
        $data = $request->validate($this->simpleRules($kind, $table, $school->id, $record->id) + ['status' => ['required', Rule::in(['active', 'inactive'])]]);
        $record->update($data);
        Audit::log("academics.{$kind}_updated", $record, "{$label} {$record->name} updated");

        return redirect()->to(route('academics.index').'#'.$tab)->with('status', "{$label} updated.");
    }

    private function simple(string $kind): array
    {
        return match ($kind) {
            'subject' => ['subjects', 'subjects', 'Subject', 'subjects'],
            'department' => ['departments', 'departments', 'Department', 'staff-setup'],
            'staff-category' => ['staffCategories', 'staff_categories', 'Staff category', 'staff-setup'],
            default => abort(404),
        };
    }

    private function simpleRules(string $kind, string $table, int $schoolId, ?int $ignore = null): array
    {
        $rules = ['name' => ['required', 'string', 'max:100', Rule::unique($table)->where('school_id', $schoolId)->ignore($ignore)]];
        if ($kind === 'subject') {
            $rules['code'] = ['nullable', 'string', 'max:20'];
        }

        return $rules;
    }
}
