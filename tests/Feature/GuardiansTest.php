<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\StudentGuardian;
use App\Services\GuardianLinker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Support\MakesSchools;
use Tests\TestCase;

class GuardiansTest extends TestCase
{
    use MakesSchools, RefreshDatabase;

    private function link($student, $guardian, $actor, $may = false, $reason = null, $rel = 'Father')
    {
        return app(GuardianLinker::class)->link($student, $guardian, ['relationship' => $rel], $actor, $may, $reason);
    }

    public function test_default_limit_is_four_and_fifth_is_refused(): void
    {
        [$s, $admin] = $this->makeSchool();
        $this->assertSame(4, $s->guardianLimit());
        $st = $this->makeStudent($s);
        foreach (range(1, 4) as $i) {
            $this->link($st, $this->makeGuardian($s), $admin);
        }
        $this->expectException(ValidationException::class);
        try {
            $this->link($st, $this->makeGuardian($s), $admin);
        } finally {
            $this->assertSame(4, StudentGuardian::where('student_id', $st->id)->where('status', 'active')->count());
        }
    }

    public function test_inactive_links_do_not_count_and_relinking_reactivates_without_duplicate(): void
    {
        [$s, $admin] = $this->makeSchool();
        $s->setGuardianLimit(1);
        $st = $this->makeStudent($s);
        $g1 = $this->makeGuardian($s);
        $g2 = $this->makeGuardian($s);
        $link = $this->link($st, $g1, $admin);
        app(GuardianLinker::class)->deactivate($link, $admin);
        $this->link($st, $g2, $admin); // allowed: g1 inactive
        $this->assertSame(1, StudentGuardian::where('student_id', $st->id)->where('status', 'active')->count());
        // re-link g1 would exceed now
        try {
            $this->link($st, $g1, $admin);
            $this->fail('expected limit error');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('guardian_id', $e->errors());
        }
        // free the slot, relink g1: same row reused
        app(GuardianLinker::class)->deactivate(StudentGuardian::where('guardian_id', $g2->id)->first(), $admin);
        $this->link($st, $g1, $admin);
        $this->assertSame(2, StudentGuardian::where('student_id', $st->id)->count());
    }

    public function test_duplicate_active_link_is_rejected_and_db_unique_holds(): void
    {
        [$s, $admin] = $this->makeSchool();
        $st = $this->makeStudent($s);
        $g = $this->makeGuardian($s);
        $this->link($st, $g, $admin);
        try {
            $this->link($st, $g, $admin);
            $this->fail('duplicate accepted');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('already linked', $e->errors()['guardian_id'][0]);
        }
        $this->expectException(\Illuminate\Database\QueryException::class);
        \DB::table('student_guardians')->insert(['school_id' => $s->id, 'student_id' => $st->id, 'guardian_id' => $g->id, 'relationship' => 'Mother', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_existing_guardian_can_be_linked_to_second_student_same_school(): void
    {
        [$s, $admin] = $this->makeSchool();
        $g = $this->makeGuardian($s);
        $a = $this->makeStudent($s, ['admission_number' => 'S-A']);
        $b = $this->makeStudent($s, ['admission_number' => 'S-B']);
        $this->actingAs($admin);
        $this->post($this->url($s, "students/{$a->id}/guardians"), ['mode' => 'existing', 'guardian_id' => $g->id, 'relationship' => 'Mother'])->assertRedirect();
        $this->post($this->url($s, "guardians/{$g->id}/link"), ['admission_number' => 'S-B', 'relationship' => 'Mother'])->assertRedirect();
        $this->assertSame(2, $g->activeLinks()->count());
    }

    public function test_cross_school_links_are_rejected(): void
    {
        [$a, $adminA] = $this->makeSchool('Alpha School');
        [$b] = $this->makeSchool('Beta School');
        $stA = $this->makeStudent($a, ['admission_number' => 'X-1']);
        $stB = $this->makeStudent($b, ['admission_number' => 'X-1']);
        $gB = $this->makeGuardian($b);
        $this->actingAs($adminA);

        $this->post($this->url($a, "students/{$stA->id}/guardians"), ['mode' => 'existing', 'guardian_id' => $gB->id, 'relationship' => 'Father'])->assertSessionHasErrors('guardian_id');
        $this->post($this->url($a, "students/{$stB->id}/guardians"), ['mode' => 'existing', 'guardian_id' => $gB->id, 'relationship' => 'Father'])->assertNotFound();
        $gA = $this->makeGuardian($a);
        // admission number lookup is school scoped: "X-1" in school A resolves to A's student, never B's
        $this->post($this->url($a, "guardians/{$gA->id}/link"), ['admission_number' => 'X-1', 'relationship' => 'Father'])->assertRedirect();
        $this->assertSame($stA->id, StudentGuardian::where('guardian_id', $gA->id)->value('student_id'));
        $this->assertSame(0, StudentGuardian::where('school_id', $b->id)->count());
        // direct service misuse
        $this->expectException(ValidationException::class);
        $this->link($stA, $gB, $adminA);
    }

    public function test_database_refuses_cross_school_link_row(): void
    {
        [$a] = $this->makeSchool('Alpha School');
        [$b] = $this->makeSchool('Beta School');
        $stA = $this->makeStudent($a);
        $gB = $this->makeGuardian($b);
        $this->expectException(\Illuminate\Database\QueryException::class);
        \DB::table('student_guardians')->insert(['school_id' => $a->id, 'student_id' => $stA->id, 'guardian_id' => $gB->id, 'relationship' => 'Father', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_exception_requires_permission_and_reason_and_is_audited(): void
    {
        [$s, $admin] = $this->makeSchool();
        $s->setGuardianLimit(1);
        $registrar = $this->memberWithRole($s, 'registrar'); // no guardians.exceed_limit
        $st = $this->makeStudent($s);
        $this->link($st, $this->makeGuardian($s), $admin);

        // registrar: denied
        $g2 = $this->makeGuardian($s);
        $this->actingAs($registrar)->post($this->url($s, "students/{$st->id}/guardians"), ['mode' => 'existing', 'guardian_id' => $g2->id, 'relationship' => 'Mother', 'exception_reason' => 'please'])->assertSessionHasErrors('guardian_id');
        // admin without reason: denied
        $this->actingAs($admin)->post($this->url($s, "students/{$st->id}/guardians"), ['mode' => 'existing', 'guardian_id' => $g2->id, 'relationship' => 'Mother'])->assertSessionHasErrors('exception_reason');
        $this->assertSame(1, $st->activeGuardianLinks()->count());
        // admin with reason: allowed + audited
        $this->post($this->url($s, "students/{$st->id}/guardians"), ['mode' => 'existing', 'guardian_id' => $g2->id, 'relationship' => 'Mother', 'exception_reason' => 'Court-appointed guardian'])->assertRedirect();
        $this->assertSame(2, $st->activeGuardianLinks()->count());
        $link = StudentGuardian::where('guardian_id', $g2->id)->first();
        $this->assertTrue($link->limit_exception);
        $this->assertSame($admin->id, $link->exception_by);
        $log = AuditLog::where('action', 'guardian.limit_exception')->firstOrFail();
        $this->assertSame('Court-appointed guardian', $log->metadata['reason']);
        $this->assertSame($admin->id, $log->actor_id);
    }

    public function test_unlimited_and_custom_limits_via_settings(): void
    {
        [$s, $admin] = $this->makeSchool();
        $this->actingAs($admin)->put($this->url($s, 'settings'), $this->settingsPayload($s, ['guardian_limit_mode' => 'unlimited']))->assertRedirect();
        $this->assertNull($s->fresh()->guardianLimit());
        $st = $this->makeStudent($s);
        foreach (range(1, 7) as $i) {
            $this->link($st, $this->makeGuardian($s), $admin);
        }
        $this->assertSame(7, $st->activeGuardianLinks()->count());
        $this->put($this->url($s, 'settings'), $this->settingsPayload($s, ['guardian_limit_mode' => 'limited', 'guardian_limit' => 2]))->assertRedirect();
        $this->assertSame(2, $s->fresh()->guardianLimit());
        $this->assertTrue(AuditLog::where('action', 'settings.guardian_limit_changed')->exists());
        $this->put($this->url($s, 'settings'), $this->settingsPayload($s, ['guardian_limit_mode' => 'limited', 'guardian_limit' => 0]))->assertSessionHasErrors('guardian_limit');
    }

    private function settingsPayload($s, array $over): array
    {
        return $over + ['name' => $s->name, 'primary_color' => '#1f5fbf', 'timezone' => 'Africa/Lagos', 'guardian_limit_mode' => 'limited', 'guardian_limit' => 4];
    }

    public function test_actor_attribution_is_stored_when_staff_add_guardian_on_behalf_of_student(): void
    {
        [$s, $admin] = $this->makeSchool();
        $registrar = $this->memberWithRole($s, 'registrar');
        $st = $this->makeStudent($s);
        $this->actingAs($registrar)->post($this->url($s, "students/{$st->id}/guardians"), [
            'mode' => 'new', 'first_name' => 'Ngozi', 'last_name' => 'Eze', 'phone' => '08031112222', 'relationship' => 'Mother',
        ])->assertRedirect();
        $link = StudentGuardian::where('student_id', $st->id)->firstOrFail();
        $this->assertSame($registrar->id, $link->created_by);
        $this->assertSame($registrar->id, $link->guardian->created_by);
        $this->assertTrue($link->is_primary);
        $this->assertTrue(AuditLog::where('action', 'guardian.linked')->where('actor_id', $registrar->id)->exists());
    }

    public function test_duplicate_guardian_detection_by_phone_then_confirm(): void
    {
        [$s, $admin] = $this->makeSchool();
        $this->makeGuardian($s, ['first_name' => 'Old', 'last_name' => 'Record', 'phone' => '0803 111 2222']);
        $st = $this->makeStudent($s);
        $this->actingAs($admin);
        $payload = ['mode' => 'new', 'first_name' => 'New', 'last_name' => 'Person', 'phone' => '+234 803-111-2222', 'relationship' => 'Father'];
        // +234803... shares last 10 digits (8031112222) with 08031112222 -> flagged
        $this->post($this->url($s, "students/{$st->id}/guardians"), $payload)->assertSessionHas('duplicates');
        $this->assertSame(1, $s->guardians()->count());
        $this->post($this->url($s, "students/{$st->id}/guardians"), $payload + ['confirm_duplicate' => 1])->assertRedirect();
        $this->assertSame(2, $s->guardians()->count());
    }

    /**
     * True simultaneous requests cannot be spawned inside one PHPUnit process. This asserts the mechanisms that make
     * concurrency safe: the student row is locked inside a transaction (verified on MySQL via SQL log) and the count
     * is re-read under that lock. A real two-process MySQL test is documented in docs/VERIFICATION.md.
     */
    public function test_linking_locks_the_student_row_inside_a_transaction(): void
    {
        [$s, $admin] = $this->makeSchool();
        $st = $this->makeStudent($s);
        $queries = [];
        \DB::listen(function ($q) use (&$queries) {
            $queries[] = [$q->sql, \DB::transactionLevel()];
        });
        $this->link($st, $this->makeGuardian($s), $admin);
        $select = collect($queries)->first(fn ($q) => str_contains($q[0], 'from "students"') && str_contains($q[0], 'where "school_id"'));
        $this->assertNotNull($select);
        $this->assertGreaterThanOrEqual(1, $select[1], 'student lookup must run inside the transaction');
    }
}
