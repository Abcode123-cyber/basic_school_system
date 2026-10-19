<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ImportBatch;
use App\Models\Student;
use App\Models\StudentGuardian;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\MakesSchools;
use Tests\TestCase;

class ImportsExportsPagesTest extends TestCase
{
    use MakesSchools, RefreshDatabase;

    private function csv(array $rows, array $header = ['admission_number', 'first_name', 'last_name', 'gender', 'date_of_birth', 'class', 'arm', 'guardian1_first_name', 'guardian1_last_name', 'guardian1_phone', 'guardian1_relationship', 'guardian2_first_name', 'guardian2_last_name', 'guardian2_relationship']): UploadedFile
    {
        $h = fopen('php://temp', 'w+');
        fputcsv($h, $header);
        foreach ($rows as $r) {
            fputcsv($h, array_pad($r, count($header), ''));
        }
        rewind($h);

        return UploadedFile::fake()->createWithContent('students.csv', stream_get_contents($h));
    }

    public function test_import_preview_reports_actionable_errors_and_confirm_imports_only_valid_rows(): void
    {
        Storage::fake('local');
        [$s, $admin] = $this->makeSchool();
        $ac = $this->makeAcademics($s);
        $this->makeStudent($s, ['admission_number' => 'EX-1', 'first_name' => 'Existing', 'last_name' => 'Kid']);
        $this->actingAs($admin);

        $file = $this->csv([
            ['N-1', 'Amina', 'Bello', 'F', '12/04/2015', 'Primary 1', 'A', 'Musa', 'Bello', '0803 123 4567', 'Father'],   // valid (guardian)
            ['EX-1', 'Dup', 'Number', 'Male', '2014-01-02'],                                                              // existing admission no.
            ['N-1', 'Again', 'Same', 'Male', '2014-01-02'],                                                              // duplicate within file
            ['N-3', 'No', 'Class', 'Male', '2014-01-02', 'Primary 9'],                                                   // unknown class
            ['N-4', 'Bad', 'Date', 'Male', '31/02/2014'],                                                                // impossible date
            ['N-5', '', 'Onlylast'],                                                                                      // missing first name
            ['N-6', 'Sibling', 'Bello', 'F', '2016-05-05', 'Primary 1', 'B', 'Musa', 'Bello', '08031234567', 'Father'],    // valid; reuses guardian
            ['N-7', 'Wrong', 'Arm', 'M', '2016-05-05', 'Primary 1', 'Z'],                                                  // unknown arm
        ]);
        $this->post($this->url($s, 'imports'), ['file' => $file])->assertRedirect();
        $batch = ImportBatch::firstOrFail();
        $this->assertSame([8, 2, 6], [$batch->total_rows, $batch->valid_rows, $batch->invalid_rows]);
        $this->assertSame(1, Student::where('school_id', $s->id)->count(), 'preview must not write students');

        $page = $this->get($this->url($s, "imports/{$batch->id}"))->assertOk();
        $page->assertSee('already exists')->assertSee('appears more than once')->assertSee('does not exist in this school')->assertSee('not a valid date')->assertSee('first name field is required')->assertSee('Arm “Z” does not exist');

        $csv = $this->get($this->url($s, "imports/{$batch->id}/errors"))->assertOk()->streamedContent();
        $this->assertStringContainsString('row_number,problems', $csv);
        $this->assertStringContainsString('Existing students are never overwritten', $csv);

        $this->post($this->url($s, "imports/{$batch->id}/confirm"))->assertRedirect();
        $this->assertSame(3, Student::where('school_id', $s->id)->count());
        $this->assertSame('Existing', Student::where('admission_number', 'EX-1')->value('first_name'), 'existing record untouched');
        $this->assertSame(1, $s->guardians()->count(), 'siblings share one guardian record');
        $this->assertSame(2, StudentGuardian::where('guardian_id', $s->guardians()->first()->id)->count());
        $this->assertSame('2015-04-12', Student::where('admission_number', 'N-1')->value('date_of_birth') ? Student::where('admission_number', 'N-1')->first()->date_of_birth->toDateString() : null);
        $this->assertSame('completed', $batch->fresh()->status);
        $this->assertSame(2, $batch->fresh()->imported_rows);
        $this->assertTrue(AuditLog::where('action', 'import.completed')->exists());
        $this->post($this->url($s, "imports/{$batch->id}/confirm"))->assertStatus(422); // cannot run twice
        Storage::disk('local')->assertMissing($batch->stored_path);
    }

    public function test_import_cannot_reference_another_schools_classes_and_enforces_guardian_limit(): void
    {
        Storage::fake('local');
        [$a, $adminA] = $this->makeSchool('Alpha School');
        [$b] = $this->makeSchool('Beta School');
        $this->makeAcademics($a);
        $b->classes()->create(['name' => 'Secret Class', 'sort_order' => 1]);
        $a->setGuardianLimit(1);
        $this->actingAs($adminA)->post($this->url($a, 'imports'), ['file' => $this->csv([
            ['I-1', 'Cross', 'School', 'M', '2015-01-01', 'Secret Class'],
            ['I-2', 'Too', 'Many', 'M', '2015-01-01', 'Primary 1', '', 'G', 'One', '', 'Father', 'G', 'Two', 'Mother'],
        ])])->assertRedirect();
        $batch = ImportBatch::firstOrFail();
        $this->assertSame(0, $batch->valid_rows);
        $this->get($this->url($a, "imports/{$batch->id}"))->assertSee('does not exist in this school')->assertSee('at most 1 active guardians');
    }

    public function test_import_permissions_and_batch_isolation(): void
    {
        Storage::fake('local');
        [$a, $adminA] = $this->makeSchool('Alpha School');
        [$b, $adminB] = $this->makeSchool('Beta School');
        $teacher = $this->memberWithRole($a, 'teacher');
        $this->actingAs($teacher)->post($this->url($a, 'imports'), ['file' => $this->csv([['I-1', 'A', 'B']])])->assertForbidden();
        $this->actingAs($adminA)->post($this->url($a, 'imports'), ['file' => $this->csv([['I-1', 'A', 'B']])])->assertRedirect();
        $batch = ImportBatch::firstOrFail();
        $this->actingAs($adminB)->get($this->url($b, "imports/{$batch->id}"))->assertNotFound();
        $this->post($this->url($b, "imports/{$batch->id}/confirm"))->assertNotFound();
        $this->get($this->url($b, "imports/{$batch->id}/errors"))->assertNotFound();
        $this->assertSame(0, Student::withoutGlobalScopes()->where('school_id', $b->id)->count());
        // wrong file types / missing columns
        $this->actingAs($adminA)->post($this->url($a, 'imports'), ['file' => UploadedFile::fake()->create('x.exe', 5)])->assertSessionHasErrors('file');
        $this->post($this->url($a, 'imports'), ['file' => UploadedFile::fake()->createWithContent('bad.csv', "foo,bar\n1,2\n")])->assertSessionHasErrors('file');
    }

    public function test_exports_require_permission_are_school_scoped_and_neutralise_formulas(): void
    {
        [$a, $adminA] = $this->makeSchool('Alpha School');
        [$b] = $this->makeSchool('Beta School');
        $this->makeStudent($a, ['first_name' => '=HYPERLINK("evil")', 'last_name' => 'Safe']);
        $this->makeStudent($b, ['first_name' => 'OtherSchool', 'last_name' => 'Kid']);
        $teacher = $this->memberWithRole($a, 'teacher');

        $this->actingAs($teacher)->get($this->url($a, 'export/students'))->assertForbidden();
        $csv = $this->actingAs($adminA)->get($this->url($a, 'export/students'))->assertOk()->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString('OtherSchool', $csv);
        $this->assertTrue(AuditLog::where('action', 'export.students')->exists());
        auth()->logout();
        $this->get($this->url($a, 'export/students'))->assertRedirect('/login');
    }

    public function test_main_pages_render_for_a_fully_populated_school(): void
    {
        [$s, $admin] = $this->makeSchool();
        $ac = $this->makeAcademics($s);
        $st = $this->makeStudent($s, [], ['academic_session_id' => $ac['session']->id, 'class_id' => $ac['p1']->id, 'class_arm_id' => $ac['a']->id]);
        $g = $this->makeGuardian($s);
        \App\Models\StudentGuardian::count();
        app(\App\Services\GuardianLinker::class)->link($st, $g, ['relationship' => 'Father'], $admin);
        $staff = $this->makeStaff($s);
        $sec = $s->customSections()->create(['profile_type' => 'student', 'title' => 'Extra']);
        $s->customFields()->create(['custom_section_id' => $sec->id, 'profile_type' => 'student', 'key' => 'k', 'label' => 'Hobby', 'type' => 'text']);
        $this->actingAs($admin);
        foreach (['', 'students', 'students/create', "students/{$st->id}", "students/{$st->id}/edit", 'students/promote', 'students/promote?from_class='.$ac['p1']->id.'&mode=promote&to_session='.$ac['session']->id.'&to_class='.$ac['p2']->id.'&arm_mode=same',
                  'guardians', 'guardians/create', "guardians/{$g->id}", "guardians/{$g->id}/edit", 'staff', 'staff/create', "staff/{$staff->id}", "staff/{$staff->id}/edit",
                  'academics', 'custom-fields', 'custom-fields?type=staff', 'imports', 'imports/new', 'imports/template', 'reports', 'access', 'settings', 'audit'] as $path) {
            $this->get($this->url($s, $path))->assertOk();
        }
        $this->get('/')->assertRedirect($this->url($s));
        auth()->logout();
        $this->get('/login')->assertOk()->assertSee('Sign in');
        $this->get('/forgot-password')->assertOk();
    }

    public function test_login_logout_and_password_reset_flow(): void
    {
        [$s, $admin] = $this->makeSchool();
        $this->post('/login', ['email' => $admin->email, 'password' => 'wrong-password'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $admin->email, 'password' => 'Password12345'])->assertRedirect();
        $this->assertAuthenticatedAs($admin);
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        // reset: same message for unknown accounts (no enumeration)
        $a = $this->post('/forgot-password', ['email' => 'nobody@example.test'])->assertSessionHas('status')->getSession()->get('status');
        $b = $this->post('/forgot-password', ['email' => $admin->email])->assertSessionHas('status')->getSession()->get('status');
        $this->assertSame($a, $b);
    }

    public function test_login_is_rate_limited(): void
    {
        $user = $this->makeUser();
        foreach (range(1, 5) as $i) {
            $this->post('/login', ['email' => $user->email, 'password' => 'bad'])->assertSessionHasErrors('email');
        }
        $this->post('/login', ['email' => $user->email, 'password' => 'Password12345'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
