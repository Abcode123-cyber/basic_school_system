<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Student;
use App\Models\StudentEnrolment;
use App\Services\EnrolmentService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Support\MakesSchools;
use Tests\TestCase;

class AcademicsStudentsTest extends TestCase
{
    use MakesSchools, RefreshDatabase;

    public function test_session_and_term_rules(): void
    {
        [$s, $admin] = $this->makeSchool();
        $this->actingAs($admin);
        $this->post($this->url($s, 'academics/sessions'), ['name' => '2026/2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-01'])->assertRedirect();
        $this->post($this->url($s, 'academics/sessions'), ['name' => '2026/2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-01'])->assertSessionHasErrors('name');
        $this->post($this->url($s, 'academics/sessions'), ['name' => 'Bad', 'starts_on' => '2027-09-01', 'ends_on' => '2027-07-01'])->assertSessionHasErrors('ends_on');
        $session = $s->sessions()->first();
        $this->post($this->url($s, "academics/sessions/{$session->id}/terms"), ['name' => 'T1', 'starts_on' => '2026-08-01', 'ends_on' => '2026-12-01'])->assertSessionHasErrors('starts_on');
        $this->post($this->url($s, "academics/sessions/{$session->id}/terms"), ['name' => 'T1', 'starts_on' => '2026-09-01', 'ends_on' => '2026-12-01'])->assertRedirect();
        $this->post($this->url($s, "academics/sessions/{$session->id}/current"))->assertRedirect();
        $this->assertSame($session->id, $s->currentSession()->id);
    }

    public function test_only_one_current_session_and_term_per_school(): void
    {
        [$s, $admin] = $this->makeSchool();
        $ac = $this->makeAcademics($s);
        $second = $s->sessions()->create(['name' => '2027/2028', 'starts_on' => '2027-09-01', 'ends_on' => '2028-07-01']);
        $this->actingAs($admin)->post($this->url($s, "academics/sessions/{$second->id}/current"))->assertRedirect();
        $this->assertSame(1, $s->sessions()->whereNotNull('current_marker')->count());
        $this->assertNull($s->currentTerm());
        $this->assertSame($second->id, $s->currentSession()->id);
    }

    public function test_student_registration_with_placement_and_per_school_admission_numbers(): void
    {
        [$a, $adminA] = $this->makeSchool('Alpha School');
        [$b, $adminB] = $this->makeSchool('Beta School');
        $ac = $this->makeAcademics($a);
        $this->makeAcademics($b);

        $this->actingAs($adminA)->post($this->url($a, 'students'), [
            'admission_number' => 'ADM-001', 'first_name' => 'Ada', 'last_name' => 'Obi', 'class_id' => $ac['p1']->id, 'class_arm_id' => $ac['a']->id,
        ])->assertRedirect();
        $student = Student::where('admission_number', 'ADM-001')->firstOrFail();
        $this->assertSame($ac['a']->id, $student->currentEnrolment->class_arm_id);

        // duplicate in same school rejected
        $this->post($this->url($a, 'students'), ['admission_number' => 'ADM-001', 'first_name' => 'X', 'last_name' => 'Y'])->assertSessionHasErrors('admission_number');
        $this->assertSame(1, Student::where('school_id', $a->id)->count());
        // same number in another school allowed
        $this->actingAs($adminB)->post($this->url($b, 'students'), ['admission_number' => 'ADM-001', 'first_name' => 'Bola', 'last_name' => 'Ade'])->assertRedirect();
        $this->assertSame(2, Student::withoutGlobalScopes()->where('admission_number', 'ADM-001')->count());
        // blank number auto-generates
        $this->actingAs($adminA)->post($this->url($a, 'students'), ['first_name' => 'Auto', 'last_name' => 'Gen'])->assertRedirect();
        $this->assertMatchesRegularExpression('#^ALP/\d\d/0001$#', Student::where('first_name', 'Auto')->value('admission_number'));
    }

    public function test_cross_school_class_arm_and_session_references_are_rejected(): void
    {
        [$a, $adminA] = $this->makeSchool('Alpha School');
        [$b] = $this->makeSchool('Beta School');
        $acA = $this->makeAcademics($a);
        $acB = $this->makeAcademics($b);
        $this->actingAs($adminA);

        $this->post($this->url($a, 'students'), ['first_name' => 'A', 'last_name' => 'B', 'class_id' => $acB['p1']->id])->assertSessionHasErrors('class_id');
        $this->post($this->url($a, 'students'), ['first_name' => 'A', 'last_name' => 'B', 'class_id' => $acA['p1']->id, 'class_arm_id' => $acB['a']->id])->assertSessionHasErrors('class_arm_id');
        $this->post($this->url($a, 'students'), ['first_name' => 'A', 'last_name' => 'B', 'class_id' => $acA['p1']->id, 'academic_session_id' => $acB['session']->id])->assertSessionHasErrors('academic_session_id');
        // arm of a different class (same school)
        $this->post($this->url($a, 'students'), ['first_name' => 'A', 'last_name' => 'B', 'class_id' => $acA['p1']->id, 'class_arm_id' => $acA['p2a']->id])->assertSessionHasErrors('class_arm_id');
        $this->assertSame(0, Student::count());

        // Service level: forging ids is refused too
        $student = $this->makeStudent($a);
        $this->expectException(ValidationException::class);
        app(EnrolmentService::class)->place($a, $student, $acA['session']->id, $acB['p1']->id, null, 'transfer', $adminA);
    }

    public function test_database_rejects_cross_school_enrolment_even_if_application_checks_are_bypassed(): void
    {
        [$a] = $this->makeSchool('Alpha School');
        [$b] = $this->makeSchool('Beta School');
        $acA = $this->makeAcademics($a);
        $acB = $this->makeAcademics($b);
        $student = $this->makeStudent($a);
        $this->expectException(QueryException::class);
        \DB::table('student_enrolments')->insert([
            'school_id' => $a->id, 'student_id' => $student->id, 'academic_session_id' => $acA['session']->id, 'class_id' => $acB['p1']->id,
            'change_type' => 'admission', 'starts_on' => '2026-09-01', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_transfer_and_promotion_preserve_history_and_failures_are_atomic(): void
    {
        [$s, $admin] = $this->makeSchool();
        $ac = $this->makeAcademics($s);
        $place = ['academic_session_id' => $ac['session']->id, 'class_id' => $ac['p1']->id, 'class_arm_id' => $ac['a']->id];
        $st1 = $this->makeStudent($s, [], $place);
        $st2 = $this->makeStudent($s, [], $place);
        $this->actingAs($admin);

        // transfer arm A -> B
        $this->post($this->url($s, "students/{$st1->id}/transfer"), ['academic_session_id' => $ac['session']->id, 'class_id' => $ac['p1']->id, 'class_arm_id' => $ac['b']->id, 'reason' => 'Balancing'])->assertRedirect();
        $this->assertSame(2, $st1->enrolments()->count());
        $this->assertSame($ac['b']->id, $st1->currentEnrolment()->first()->class_arm_id);
        $this->assertSame(1, StudentEnrolment::where('student_id', $st1->id)->whereNotNull('current_marker')->count());
        $this->assertNotNull($st1->enrolments()->whereNull('current_marker')->first()->ends_on);

        // promotion: one student's enrolment changed underneath -> whole batch rolls back
        $st2c = $st2->currentEnrolment()->first();
        $st2c->forceFill(['current_marker' => null])->save();
        app(EnrolmentService::class)->place($s, $st2, $ac['session']->id, $ac['p2']->id, null, 'transfer', $admin); // st2 now already in P2
        $before = StudentEnrolment::count();
        $this->post($this->url($s, 'students/promote'), [
            'from_class' => $ac['p1']->id, 'mode' => 'promote', 'to_session' => $ac['session']->id, 'to_class' => $ac['p2']->id, 'arm_mode' => 'same',
            'student_ids' => [$st1->id, $st2->id],
        ])->assertSessionHasErrors('student_ids');
        $this->assertSame($before, StudentEnrolment::count(), 'failed promotion must not leave partial changes');
        $this->assertSame($ac['p1']->id, $st1->currentEnrolment()->first()->class_id);

        // successful promotion keeps old row
        $this->post($this->url($s, 'students/promote'), [
            'from_class' => $ac['p1']->id, 'mode' => 'promote', 'to_session' => $ac['session']->id, 'to_class' => $ac['p2']->id, 'arm_mode' => 'same', 'student_ids' => [$st1->id],
        ])->assertRedirect(route('students.index', ['school' => $s->slug]));
        $this->assertSame($ac['p2']->id, $st1->currentEnrolment()->first()->class_id);
        $this->assertSame(3, $st1->enrolments()->count());
        $this->assertTrue(AuditLog::where('action', 'student.promotion')->exists());
    }

    public function test_status_change_requires_reason_and_closes_placement(): void
    {
        [$s, $admin] = $this->makeSchool();
        $ac = $this->makeAcademics($s);
        $st = $this->makeStudent($s, [], ['academic_session_id' => $ac['session']->id, 'class_id' => $ac['p1']->id, 'class_arm_id' => null]);
        $this->actingAs($admin);
        $this->patch($this->url($s, "students/{$st->id}/status"), ['status' => 'withdrawn'])->assertSessionHasErrors('reason');
        $this->patch($this->url($s, "students/{$st->id}/status"), ['status' => 'withdrawn', 'reason' => 'Relocated'])->assertRedirect();
        $this->assertSame('withdrawn', $st->fresh()->status);
        $this->assertNull($st->currentEnrolment()->first());
        $this->assertTrue(AuditLog::where('action', 'student.status_changed')->exists());
    }

    public function test_student_list_search_filters_and_pagination(): void
    {
        [$s, $admin] = $this->makeSchool();
        $ac = $this->makeAcademics($s);
        $place = ['academic_session_id' => $ac['session']->id, 'class_id' => $ac['p1']->id, 'class_arm_id' => null];
        $this->makeStudent($s, ['first_name' => 'Zainab', 'last_name' => 'Musa', 'admission_number' => 'Z-1'], $place);
        $this->makeStudent($s, ['first_name' => 'Chidi', 'last_name' => 'Eze', 'admission_number' => 'C-1']);
        foreach (range(1, 25) as $i) {
            $this->makeStudent($s, ['first_name' => 'Bulk', 'last_name' => 'Kid'.$i]);
        }
        $this->actingAs($admin);
        $this->get($this->url($s, 'students?q=zain'))->assertSee('Musa, Zainab')->assertDontSee('Eze, Chidi');
        $this->get($this->url($s, 'students?q=C-1'))->assertSee('Eze, Chidi');
        $this->get($this->url($s, 'students?class_id='.$ac['p1']->id))->assertSee('Musa, Zainab')->assertDontSee('Eze, Chidi');
        $this->get($this->url($s, 'students'))->assertSee('Next')->assertSee('Showing 1–20 of 27');
        $this->get($this->url($s, 'students?q=nobody-matches'))->assertSee('No students match');
    }
}
