<?php

namespace App\Http\Controllers;

use App\Models\ClassArm;
use App\Models\School;
use App\Models\StaffEmployment;
use App\Models\StaffProfile;
use App\Models\User;
use App\Services\PlatformSettings;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Employment history, qualifications, documents and assignments for one staff profile. */
class StaffRecordsController extends Controller
{
    public static function employmentRules(School $school): array
    {
        return [
            'job_title' => ['required', 'string', 'max:120'],
            'department_id' => ['nullable', Rule::exists('departments', 'id')->where('school_id', $school->id)],
            'staff_category_id' => ['nullable', Rule::exists('staff_categories', 'id')->where('school_id', $school->id)],
            'employment_type' => ['required', Rule::in(array_keys(StaffEmployment::TYPES))],
            'starts_on' => ['required', 'date', 'before_or_equal:today'],
        ];
    }

    /** Close any open employment period and start a new one. The previous row is kept as history. */
    public static function openEmployment(School $school, StaffProfile $staff, array $data, User $actor, string $status = 'active', ?string $reason = null): StaffEmployment
    {
        StaffEmployment::withoutGlobalScopes()->where('staff_profile_id', $staff->id)->whereNotNull('current_marker')
            ->update(['current_marker' => null, 'ends_on' => $data['starts_on']]);

        $e = (new StaffEmployment)->forceFill([
            'school_id' => $school->id, 'staff_profile_id' => $staff->id,
            'department_id' => $data['department_id'] ?? null, 'staff_category_id' => $data['staff_category_id'] ?? null,
            'job_title' => $data['job_title'], 'employment_type' => $data['employment_type'], 'status' => $status,
            'starts_on' => $data['starts_on'], 'current_marker' => $staff->id, 'reason' => $reason, 'created_by' => $actor->id,
        ]);
        $e->save();

        return $e;
    }

    private function staff(int $id): StaffProfile
    {
        return $this->school()->staff()->findOrFail($id);
    }

    public function changeEmployment(Request $request, int $id)
    {
        $school = $this->school();
        $staff = $this->staff($id);
        $data = $request->validate(self::employmentRules($school) + [
            'status' => ['required', Rule::in(array_keys(StaffEmployment::STATUSES))],
            'reason' => ['required', 'string', 'max:190'],
        ]);
        $from = $staff->currentEmployment;
        DB::transaction(function () use ($school, $staff, $data, $request) {
            self::openEmployment($school, $staff, $data, $request->user(), $data['status'], $data['reason']);
        });
        Audit::log('staff.employment_changed', $staff, "{$staff->fullName()}: {$data['job_title']} ({$data['status']})", [
            'from_status' => $from?->status, 'to_status' => $data['status'], 'from_title' => $from?->job_title, 'reason' => $data['reason'],
        ]);

        return redirect()->to(route('staff.show', $staff->id).'#employment')->with('status', 'Employment record updated. The previous record is kept in the history.');
    }

    public function storeQualification(Request $request, int $id)
    {
        $staff = $this->staff($id);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'], 'institution' => ['nullable', 'string', 'max:150'],
            'year_obtained' => ['nullable', 'integer', 'between:1950,'.now()->year],
        ]);
        $this->school()->staff()->findOrFail($staff->id)->qualifications()->create($data);
        Audit::log('staff.qualification_added', $staff, "Qualification added for {$staff->fullName()}", ['title' => $data['title']]);

        return redirect()->to(route('staff.show', $staff->id).'#documents')->with('status', 'Qualification added.');
    }

    public function destroyQualification(int $id, int $qid)
    {
        $staff = $this->staff($id);
        $q = $staff->qualifications()->findOrFail($qid);
        $q->delete();
        Audit::log('staff.qualification_removed', $staff, "Qualification removed for {$staff->fullName()}", ['title' => $q->title]);

        return redirect()->to(route('staff.show', $staff->id).'#documents')->with('status', 'Qualification removed.');
    }

    public function storeDocument(Request $request, int $id)
    {
        $school = $this->school();
        $staff = $this->staff($id);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'document_type' => ['required', Rule::in(['certificate', 'cv', 'id', 'contract', 'other'])],
            'file' => ['required', 'file', 'max:'.app(PlatformSettings::class)->uploadLimitKb(), 'mimes:pdf,jpg,jpeg,png,doc,docx'],
        ]);
        $file = $request->file('file');
        $path = $file->storeAs("schools/{$school->id}/staff/{$staff->id}", bin2hex(random_bytes(12)).'.'.$file->extension(), 'local');
        $doc = $staff->documents()->create([
            'title' => $data['title'], 'document_type' => $data['document_type'], 'path' => $path,
            'original_name' => mb_substr(preg_replace('/[^\w\s.\-()]/u', '_', $file->getClientOriginalName()), 0, 190),
            'mime_type' => $file->getMimeType(), 'size' => $file->getSize(),
        ]);
        $doc->forceFill(['uploaded_by' => $request->user()->id])->save();
        Audit::log('staff.document_uploaded', $staff, "Document “{$doc->title}” uploaded for {$staff->fullName()}", ['document_id' => $doc->id]);

        return redirect()->to(route('staff.show', $staff->id).'#documents')->with('status', 'Document uploaded.');
    }

    public function downloadDocument(int $id, int $did)
    {
        $school = $this->school();
        $doc = $this->staff($id)->documents()->findOrFail($did);
        abort_unless(str_starts_with($doc->path, "schools/{$school->id}/") && Storage::disk('local')->exists($doc->path), 404);
        Audit::log('staff.document_downloaded', $doc->staff, "Document “{$doc->title}” downloaded", ['document_id' => $doc->id]);

        return Storage::disk('local')->download($doc->path, $doc->original_name);
    }

    public function destroyDocument(int $id, int $did)
    {
        $staff = $this->staff($id);
        $doc = $staff->documents()->findOrFail($did);
        Storage::disk('local')->delete($doc->path);
        $doc->delete();
        Audit::log('staff.document_deleted', $staff, "Document “{$doc->title}” deleted", ['document_id' => $doc->id]);

        return redirect()->to(route('staff.show', $staff->id).'#documents')->with('status', 'Document deleted.');
    }

    public function storeClassAssignment(Request $request, int $id)
    {
        $school = $this->school();
        $staff = $this->staff($id);
        $data = $request->validate([
            'academic_session_id' => ['required', Rule::exists('academic_sessions', 'id')->where('school_id', $school->id)],
            'class_id' => ['required', Rule::exists('classes', 'id')->where('school_id', $school->id)],
            'class_arm_id' => ['nullable', 'integer'],
        ]);
        if (! empty($data['class_arm_id']) && ! ClassArm::where('school_id', $school->id)->where('class_id', $data['class_id'])->whereKey($data['class_arm_id'])->exists()) {
            throw ValidationException::withMessages(['class_arm_id' => 'That arm does not belong to the selected class.']);
        }
        $exists = $staff->classAssignments()->where($data)->exists();
        if (! $exists) {
            $staff->classAssignments()->create($data + ['role' => 'class_teacher']);
            Audit::log('staff.class_assigned', $staff, "{$staff->fullName()} assigned as class teacher", $data);
        }

        return redirect()->to(route('staff.show', $staff->id).'#assignments')->with('status', 'Class assignment saved.');
    }

    public function destroyClassAssignment(int $id, int $aid)
    {
        $staff = $this->staff($id);
        $staff->classAssignments()->findOrFail($aid)->delete();
        Audit::log('staff.class_unassigned', $staff, "Class assignment removed from {$staff->fullName()}");

        return redirect()->to(route('staff.show', $staff->id).'#assignments')->with('status', 'Class assignment removed.');
    }

    public function storeSubjectAssignment(Request $request, int $id)
    {
        $school = $this->school();
        $staff = $this->staff($id);
        $data = $request->validate([
            'academic_session_id' => ['required', Rule::exists('academic_sessions', 'id')->where('school_id', $school->id)],
            'subject_id' => ['required', Rule::exists('subjects', 'id')->where('school_id', $school->id)],
            'class_id' => ['required', Rule::exists('classes', 'id')->where('school_id', $school->id)],
        ]);
        if (! $staff->subjectAssignments()->where($data)->exists()) {
            $staff->subjectAssignments()->create($data);
            Audit::log('staff.subject_assigned', $staff, "Subject assigned to {$staff->fullName()}", $data);
        }

        return redirect()->to(route('staff.show', $staff->id).'#assignments')->with('status', 'Subject assignment saved.');
    }

    public function destroySubjectAssignment(int $id, int $aid)
    {
        $staff = $this->staff($id);
        $staff->subjectAssignments()->findOrFail($aid)->delete();
        Audit::log('staff.subject_unassigned', $staff, "Subject assignment removed from {$staff->fullName()}");

        return redirect()->to(route('staff.show', $staff->id).'#assignments')->with('status', 'Subject assignment removed.');
    }
}
