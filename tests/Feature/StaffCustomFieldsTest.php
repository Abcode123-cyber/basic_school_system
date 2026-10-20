<?php

namespace Tests\Feature;

use App\Models\CustomFieldValue;
use App\Models\SchoolMembership;
use App\Models\StaffDocument;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\MakesSchools;
use Tests\TestCase;

class StaffCustomFieldsTest extends TestCase
{
    use MakesSchools, RefreshDatabase;

    public function test_staff_creation_creates_profile_and_employment_history(): void
    {
        [$s, $admin] = $this->makeSchool();
        $dept = $s->departments()->create(['name' => 'Teaching']);
        $this->actingAs($admin)->post($this->url($s, 'staff'), [
            'first_name' => 'Grace', 'last_name' => 'Ibe', 'job_title' => 'Teacher', 'employment_type' => 'full_time', 'starts_on' => '2025-09-01', 'department_id' => $dept->id,
        ])->assertRedirect();
        $staff = $s->staff()->firstOrFail();
        $this->assertMatchesRegularExpression('#^STF/\d\d/0001$#', $staff->staff_number);
        $this->assertSame('active', $staff->currentEmployment->status);
    }

    public function test_employment_status_is_separate_from_account_and_membership_status(): void
    {
        [$s, $admin] = $this->makeSchool();
        $user = $this->memberWithRole($s, 'teacher');
        $membership = SchoolMembership::where('user_id', $user->id)->first();
        $staff = $this->makeStaff($s);
        $staff->forceFill(['membership_id' => $membership->id])->save();
        $this->actingAs($admin)->post($this->url($s, 'staff').'/'.$staff->id.'/employment', [
            'job_title' => 'Teacher', 'employment_type' => 'full_time', 'starts_on' => '2025-01-01', 'status' => 'active', 'reason' => 'Hired',
        ])->assertRedirect();
        $this->post($this->url($s, "staff/{$staff->id}/employment"), [
            'job_title' => 'Teacher', 'employment_type' => 'full_time', 'starts_on' => '2026-01-01', 'status' => 'resigned', 'reason' => 'Resigned',
        ])->assertRedirect();

        $this->assertSame('resigned', $staff->currentEmployment()->first()->status);
        $this->assertSame(2, $staff->employments()->count(), 'history kept');
        $this->assertSame('active', $membership->fresh()->status, 'membership untouched by employment change');
        $this->assertSame('active', $user->fresh()->status, 'account untouched by employment change');
        $this->actingAs($user)->get($this->url($s, 'students'))->assertOk();
    }

    public function test_employment_rejects_other_schools_department(): void
    {
        [$a, $adminA] = $this->makeSchool('Alpha School');
        [$b] = $this->makeSchool('Beta School');
        $deptB = $b->departments()->create(['name' => 'Teaching']);
        $staff = $this->makeStaff($a);
        $this->actingAs($adminA)->post($this->url($a, "staff/{$staff->id}/employment"), [
            'job_title' => 'X', 'employment_type' => 'full_time', 'starts_on' => '2025-01-01', 'status' => 'active', 'reason' => 'r', 'department_id' => $deptB->id,
        ])->assertSessionHasErrors('department_id');
        $this->post($this->url($a, 'staff'), ['first_name' => 'A', 'last_name' => 'B', 'job_title' => 'T', 'employment_type' => 'full_time', 'starts_on' => '2025-01-01', 'department_id' => $deptB->id])->assertSessionHasErrors('department_id');
    }

    public function test_assignments_reject_cross_school_references(): void
    {
        [$a, $adminA] = $this->makeSchool('Alpha School');
        [$b] = $this->makeSchool('Beta School');
        $acA = $this->makeAcademics($a);
        $acB = $this->makeAcademics($b);
        $subjB = $b->subjects()->create(['name' => 'Maths']);
        $subjA = $a->subjects()->create(['name' => 'Maths']);
        $staff = $this->makeStaff($a);
        $this->actingAs($adminA);
        $this->post($this->url($a, "staff/{$staff->id}/class-assignments"), ['academic_session_id' => $acA['session']->id, 'class_id' => $acB['p1']->id])->assertSessionHasErrors('class_id');
        $this->post($this->url($a, "staff/{$staff->id}/class-assignments"), ['academic_session_id' => $acA['session']->id, 'class_id' => $acA['p1']->id, 'class_arm_id' => $acB['a']->id])->assertSessionHasErrors('class_arm_id');
        $this->post($this->url($a, "staff/{$staff->id}/subject-assignments"), ['academic_session_id' => $acA['session']->id, 'class_id' => $acA['p1']->id, 'subject_id' => $subjB->id])->assertSessionHasErrors('subject_id');
        $this->post($this->url($a, "staff/{$staff->id}/subject-assignments"), ['academic_session_id' => $acA['session']->id, 'class_id' => $acA['p1']->id, 'subject_id' => $subjA->id])->assertRedirect();
        $this->assertSame(1, $staff->subjectAssignments()->count());
    }

    public function test_staff_documents_are_private_and_authorized(): void
    {
        Storage::fake('local');
        [$a, $adminA] = $this->makeSchool('Alpha School');
        [$b, $adminB] = $this->makeSchool('Beta School');
        $staff = $this->makeStaff($a);

        $this->actingAs($adminA)->post($this->url($a, "staff/{$staff->id}/documents"), [
            'title' => 'Certificate', 'document_type' => 'certificate', 'file' => UploadedFile::fake()->create('cert.pdf', 100, 'application/pdf'),
        ])->assertRedirect();
        $doc = StaffDocument::firstOrFail();
        Storage::disk('local')->assertExists($doc->path);
        $this->assertStringStartsWith("schools/{$a->id}/staff/{$staff->id}/", $doc->path);
        $this->assertDirectoryDoesNotExist(public_path('storage'));

        $this->get($this->url($a, "staff/{$staff->id}/documents/{$doc->id}"))->assertOk()->assertDownload('cert.pdf');
        // other school's admin
        $this->actingAs($adminB)->get($this->url($a, "staff/{$staff->id}/documents/{$doc->id}"))->assertNotFound();
        $this->get($this->url($b, "staff/{$staff->id}/documents/{$doc->id}"))->assertNotFound();
        // same school but without staff.documents permission
        $teacher = $this->memberWithRole($a, 'teacher');
        $this->actingAs($teacher)->get($this->url($a, "staff/{$staff->id}/documents/{$doc->id}"))->assertForbidden();
        $viewer = $this->memberWithRole($a, 'viewer'); // staff.view but not staff.documents
        $this->actingAs($viewer)->get($this->url($a, "staff/{$staff->id}/documents/{$doc->id}"))->assertForbidden();
        $this->get($this->url($a, "staff/{$staff->id}"))->assertOk()->assertDontSee('cert.pdf');
        // guests
        auth()->logout();
        $this->get($this->url($a, "staff/{$staff->id}/documents/{$doc->id}"))->assertRedirect('/login');
        // dangerous types refused
        $this->actingAs($adminA)->post($this->url($a, "staff/{$staff->id}/documents"), ['title' => 'x', 'document_type' => 'other', 'file' => UploadedFile::fake()->create('shell.php', 1, 'application/x-php')])->assertSessionHasErrors('file');
    }

    private function field(string $profile, string $type, array $extra = []): array
    {
        return $extra + ['custom_section_id' => $this->sectionId, 'label' => 'F '.$type, 'type' => $type];
    }

    private int $sectionId = 0;

    public function test_custom_fields_build_validate_and_store_per_type(): void
    {
        [$s, $admin] = $this->makeSchool();
        $this->actingAs($admin);
        $this->post($this->url($s, 'custom-fields/sections'), ['profile_type' => 'student', 'title' => 'Medical'])->assertRedirect();
        $this->sectionId = $s->customSections()->first()->id;
        $this->post($this->url($s, 'custom-fields/fields'), $this->field('student', 'select', ['label' => 'Blood group', 'options' => "A\nB\nO", 'is_required' => 1]))->assertRedirect();
        $this->post($this->url($s, 'custom-fields/fields'), $this->field('student', 'number', ['label' => 'Weight']))->assertRedirect();
        $this->post($this->url($s, 'custom-fields/fields'), $this->field('student', 'multiselect', ['label' => 'Allergies', 'options' => "Peanuts\nDust"]))->assertRedirect();
        $this->post($this->url($s, 'custom-fields/fields'), $this->field('student', 'checkbox', ['label' => 'Consent']))->assertRedirect();
        $this->post($this->url($s, 'custom-fields/fields'), $this->field('student', 'select', ['label' => 'Empty select']))->assertSessionHasErrors('options');
        $f = fn ($label) => $s->customFields()->where('label', $label)->firstOrFail();
        $blood = $f('Blood group');
        $weight = $f('Weight');
        $allergy = $f('Allergies');
        $consent = $f('Consent');

        $base = ['first_name' => 'Ada', 'last_name' => 'Obi'];
        $this->post($this->url($s, 'students'), $base)->assertSessionHasErrors("cf.{$blood->id}");                                   // required
        $this->post($this->url($s, 'students'), $base + ['cf' => [$blood->id => 'Z']])->assertSessionHasErrors("cf.{$blood->id}"); // not an option
        $this->post($this->url($s, 'students'), $base + ['cf' => [$blood->id => 'A', $weight->id => 'heavy']])->assertSessionHasErrors("cf.{$weight->id}");
        $this->post($this->url($s, 'students'), $base + ['cf' => [$blood->id => 'A', $allergy->id => ['Bees']]])->assertSessionHasErrors("cf.{$allergy->id}.0");
        $this->post($this->url($s, 'students'), $base + ['cf' => [$blood->id => 'O', $weight->id => '31.5', $allergy->id => ['Dust', 'Peanuts'], $consent->id => '1']])->assertRedirect();

        $student = $s->students()->firstOrFail();
        $vals = CustomFieldValue::where('student_id', $student->id)->get()->keyBy('custom_field_id');
        $this->assertSame('O', $vals[$blood->id]->value_text);
        $this->assertEquals(31.5, (float) $vals[$weight->id]->value_number);
        $this->assertSame(['Dust', 'Peanuts'], $vals[$allergy->id]->value_json);
        $this->assertSame('1', $vals[$consent->id]->value_text);
        $this->get($this->url($s, "students/{$student->id}"))->assertSee('Blood group')->assertSee('31.5')->assertSee('Dust, Peanuts');

        // deactivate: values survive and still display; the field leaves the form
        $this->put($this->url($s, "custom-fields/fields/{$blood->id}"), ['label' => 'Blood group', 'custom_section_id' => $blood->custom_section_id, 'sort_order' => 1, 'is_active' => 0, 'is_required' => 0, 'options' => "A\nB\nO"])->assertRedirect();
        $this->assertFalse($blood->fresh()->is_active);
        $this->assertSame(1, CustomFieldValue::where('custom_field_id', $blood->id)->count());
        $this->get($this->url($s, "students/{$student->id}"))->assertSee('Inactive field');
        $this->get($this->url($s, "students/{$student->id}/edit"))->assertDontSee('Blood group');
        // saving profile without the inactive field keeps the value
        $this->put($this->url($s, "students/{$student->id}"), ['first_name' => 'Ada', 'last_name' => 'Obi', 'admission_number' => $student->admission_number])->assertRedirect();
        $this->assertSame(1, CustomFieldValue::where('custom_field_id', $blood->id)->count());
    }

    public function test_custom_fields_are_school_scoped(): void
    {
        [$a, $adminA] = $this->makeSchool('Alpha School');
        [$b, $adminB] = $this->makeSchool('Beta School');
        $secB = $b->customSections()->create(['profile_type' => 'student', 'title' => 'Secret']);
        $fieldB = $b->customFields()->create(['custom_section_id' => $secB->id, 'profile_type' => 'student', 'key' => 'secret', 'label' => 'Secret field', 'type' => 'text']);
        $stA = $this->makeStudent($a);

        $this->actingAs($adminA);
        $this->get($this->url($a, 'custom-fields'))->assertDontSee('Secret field');
        $this->put($this->url($a, "custom-fields/fields/{$fieldB->id}"), ['label' => 'Hijacked', 'custom_section_id' => $secB->id, 'sort_order' => 1])->assertNotFound();
        $this->post($this->url($a, 'custom-fields/fields'), ['custom_section_id' => $secB->id, 'label' => 'Injected', 'type' => 'text'])->assertSessionHasErrors('custom_section_id');
        // submitting another school's field id in a student payload stores nothing
        $this->put($this->url($a, "students/{$stA->id}"), ['first_name' => 'A', 'last_name' => 'B', 'admission_number' => $stA->admission_number, 'cf' => [$fieldB->id => 'leak']])->assertRedirect();
        $this->assertSame(0, CustomFieldValue::withoutGlobalScopes()->where('custom_field_id', $fieldB->id)->count());
        // and the DB refuses a forged cross-school value row
        $this->expectException(QueryException::class);
        \DB::table('custom_field_values')->insert(['school_id' => $a->id, 'custom_field_id' => $fieldB->id, 'student_id' => $stA->id, 'value_text' => 'x', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_private_custom_file_field_requires_authorization(): void
    {
        Storage::fake('local');
        [$a, $adminA] = $this->makeSchool('Alpha School');
        [$b, $adminB] = $this->makeSchool('Beta School');
        $sec = $a->customSections()->create(['profile_type' => 'student', 'title' => 'Docs']);
        $field = $a->customFields()->create(['custom_section_id' => $sec->id, 'profile_type' => 'student', 'key' => 'birth_cert', 'label' => 'Birth certificate', 'type' => 'file']);
        $st = $this->makeStudent($a);
        $this->actingAs($adminA)->put($this->url($a, "students/{$st->id}"), [
            'first_name' => 'A', 'last_name' => 'B', 'admission_number' => $st->admission_number, 'cf' => [$field->id => UploadedFile::fake()->create('bc.pdf', 50, 'application/pdf')],
        ])->assertRedirect();
        $this->get($this->url($a, "students/{$st->id}/files/{$field->id}"))->assertOk();
        $this->actingAs($adminB)->get($this->url($a, "students/{$st->id}/files/{$field->id}"))->assertNotFound();
        auth()->logout();
        $this->get($this->url($a, "students/{$st->id}/files/{$field->id}"))->assertRedirect('/login');
    }
}
