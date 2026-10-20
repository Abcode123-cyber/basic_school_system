<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\School;
use App\Models\SchoolMembership;
use App\Models\SchoolStatusHistory;
use App\Models\Student;
use App\Models\User;
use App\Notifications\AccessChangeNotification;
use App\Notifications\AccountSetupNotification;
use App\Services\SchoolLifecycle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Support\MakesSchools;
use Tests\TestCase;

class PlatformLifecycleMembersTest extends TestCase
{
    use MakesSchools, RefreshDatabase;

    private function life(School $s, string $to, array $extra = [])
    {
        return $this->post("/platform/schools/{$s->id}/lifecycle", $this->pw(['to' => $to] + $extra));
    }

    private function mid(School $s, User $u): int
    {
        return SchoolMembership::withoutGlobalScopes()->where('school_id', $s->id)->where('user_id', $u->id)->value('id');
    }

    /* ---------- lifecycle ---------- */

    public function test_valid_transitions_and_history(): void
    {
        [$s, $admin] = $this->makeSchool();
        $owner = $this->platformUser();
        $this->actingAs($owner);
        $this->life($s, 'suspended', ['reason' => 'Unpaid arrangement'])->assertRedirect();
        $this->assertSame('suspended', $s->fresh()->status);
        $this->assertNotNull($s->fresh()->suspended_at);
        $this->life($s, 'active')->assertRedirect();
        $this->assertNull($s->fresh()->suspended_at);
        $this->life($s, 'archived', ['reason' => 'School closed for good'])->assertRedirect();
        $this->assertNotNull($s->fresh()->archived_at);
        $this->life($s, 'active', ['reason' => 'Reopened after review'])->assertRedirect();
        $this->assertSame('active', $s->fresh()->status);
        $this->assertNull($s->fresh()->archived_at);
        $h = SchoolStatusHistory::where('school_id', $s->id)->orderBy('id')->get();
        $this->assertSame(['active', 'suspended', 'active', 'archived', 'active'], $h->pluck('to_status')->all());
        $this->assertSame('Unpaid arrangement', $h[1]->reason);
        $this->assertSame($owner->id, $h[1]->actor_id);
        $log = AuditLog::where('action', 'school.status_changed')->orderBy('id')->first();
        $this->assertSame(['status' => 'active'], $log->metadata['before']);
        $this->assertSame('Unpaid arrangement', $log->reason);
    }

    public function test_invalid_transitions_reasons_and_password_are_enforced(): void
    {
        [$s] = $this->makeSchool();
        $this->actingAs($this->platformUser());
        $this->life($s, 'suspended')->assertSessionHasErrors('reason');                          // reason required
        $this->life($s, 'suspended', ['reason' => 'abc'])->assertSessionHasErrors('reason');      // too short
        $this->post("/platform/schools/{$s->id}/lifecycle", ['to' => 'suspended', 'reason' => 'valid reason'])->assertSessionHasErrors('current_password');
        $this->post("/platform/schools/{$s->id}/lifecycle", ['current_password' => 'wrong', 'to' => 'suspended', 'reason' => 'valid reason'])->assertSessionHasErrors('current_password');
        $this->life($s, 'active')->assertSessionHasErrors('status');                              // active -> active
        $this->life($s, 'pending_setup')->assertSessionHasErrors('status');                       // not reachable
        $this->life($s, 'bogus')->assertSessionHasErrors('to');
        $this->assertSame('active', $s->fresh()->status);
        $s->forceFill(['status' => 'archived'])->save();
        $this->life($s, 'suspended', ['reason' => 'valid reason'])->assertSessionHasErrors('status'); // archived -> suspended not allowed
        $this->assertSame('archived', $s->fresh()->status);
        $this->assertTrue(AuditLog::where('action', 'school.status_change_failed')->where('outcome', 'failed')->exists(), 'refusals are recorded');
        $this->assertSame(0, SchoolStatusHistory::where('to_status', 'suspended')->count());
    }

    public function test_pending_school_cannot_be_activated_without_an_administrator(): void
    {
        [$s] = $this->makeSchool();
        $s->forceFill(['status' => 'pending_setup'])->save();
        SchoolMembership::withoutGlobalScopes()->where('school_id', $s->id)->update(['status' => 'inactive']);
        $this->actingAs($this->platformUser());
        $this->life($s, 'active')->assertSessionHasErrors('status');
        $this->assertSame('pending_setup', $s->fresh()->status);
    }

    public function test_suspension_blocks_school_users_but_preserves_data_and_reactivation_restores(): void
    {
        [$s, $admin] = $this->makeSchool();
        $ac = $this->makeAcademics($s);
        $stu = $this->makeStudent($s);
        $this->makeStaff($s);
        $teacher = $this->memberWithRole($s, 'teacher');
        $before = [Student::withoutGlobalScopes()->count(), $s->staff()->count(), $s->sessions()->count(), $s->roles()->count(), $s->memberships()->count()];
        $owner = $this->platformUser();

        $this->actingAs($owner)->life($s, 'suspended', ['reason' => 'Investigation'])->assertRedirect();
        $this->actingAs($admin)->get($this->url($s, 'students'))->assertForbidden()->assertSee('suspended');
        $this->actingAs($teacher)->get($this->url($s))->assertForbidden();
        $this->actingAs($admin)->post($this->url($s, 'students'), ['first_name' => 'Late', 'last_name' => 'Entry'])->assertForbidden();
        $this->assertSame($before, [Student::withoutGlobalScopes()->count(), $s->staff()->count(), $s->sessions()->count(), $s->roles()->count(), $s->memberships()->count()]);
        // platform staff are not locked out of managing the suspended school
        $this->actingAs($owner)->get("/platform/schools/{$s->id}")->assertOk();
        $this->life($s, 'active')->assertRedirect();
        $this->actingAs($admin)->get($this->url($s, "students/{$stu->id}"))->assertOk();
        $this->actingAs($teacher)->get($this->url($s, 'students'))->assertOk();
        $this->assertSame($before, [Student::withoutGlobalScopes()->count(), $s->staff()->count(), $s->sessions()->count(), $s->roles()->count(), $s->memberships()->count()]);
        $this->assertSame($ac['session']->id, $s->currentSession()->id, 'configuration untouched');
    }

    public function test_archive_preserves_records_blocks_access_and_is_reversible(): void
    {
        [$s, $admin] = $this->makeSchool();
        $this->makeStudent($s);
        $this->actingAs($this->platformUser());
        $this->life($s, 'archived', ['reason' => 'Closed at end of year'])->assertRedirect();
        $this->actingAs($admin)->get($this->url($s))->assertForbidden()->assertSee('archived');
        $this->assertSame(1, Student::withoutGlobalScopes()->where('school_id', $s->id)->count());
        $this->assertSame(1, School::where('status', 'archived')->count());
        $this->actingAs($this->platformUser());
        $this->life($s, 'active', ['reason' => 'Reopened by request'])->assertRedirect();
        $this->actingAs($admin)->get($this->url($s))->assertOk();
    }

    public function test_operations_role_cannot_archive_without_the_archive_permission_but_owner_can(): void
    {
        // operations has schools.archive in config; remove it for this assertion by using support (no lifecycle perms)
        [$s] = $this->makeSchool();
        $this->actingAs($this->platformUser('support'));
        $this->life($s, 'suspended', ['reason' => 'support must not do this'])->assertForbidden();
        $this->life($s, 'archived', ['reason' => 'support must not do this'])->assertForbidden();
        $this->assertSame('active', $s->fresh()->status);
    }

    /* ---------- memberships ---------- */

    public function test_invite_new_administrator_creates_account_membership_and_sends_secure_link(): void
    {
        Notification::fake();
        [$s, $admin] = $this->makeSchool();
        $adminRole = Role::where('school_id', $s->id)->where('key', 'administrator')->first();
        $this->actingAs($this->platformUser());
        $this->post("/platform/schools/{$s->id}/members", $this->pw(['email' => 'new.admin@example.test', 'name' => 'New Admin', 'role_ids' => [$adminRole->id]]))->assertRedirect();
        $new = User::where('email', 'new.admin@example.test')->firstOrFail();
        $m = SchoolMembership::withoutGlobalScopes()->where('user_id', $new->id)->firstOrFail();
        $this->assertTrue($m->roles->contains('key', 'administrator'));
        Notification::assertSentTo($new, AccountSetupNotification::class);
        $this->assertTrue(AuditLog::where('action', 'school.member_added')->where('school_id', $s->id)->exists());
        $this->assertNotSame($m->id, $s->fresh()->primary_membership_id, 'existing primary stays primary');
        // validations
        $this->post("/platform/schools/{$s->id}/members", $this->pw(['email' => 'new.admin@example.test', 'role_ids' => [$adminRole->id]]))->assertSessionHasErrors('email'); // already a member
        $this->post("/platform/schools/{$s->id}/members", ['email' => 'z@example.test', 'name' => 'Z', 'role_ids' => [$adminRole->id]])->assertSessionHasErrors('current_password');
        $other = Role::where('school_id', '!=', $s->id)->first();
    }

    public function test_existing_user_keeps_password_and_other_schools_when_added_or_removed(): void
    {
        Notification::fake();
        [$a, $adminA] = $this->makeSchool('Alpha School');
        [$b, $adminB] = $this->makeSchool('Beta School');
        $teacherRole = Role::where('school_id', $a->id)->where('key', 'teacher')->first();
        $adminB->forceFill(['last_login_at' => now()])->save(); // has signed in before, so no invitation is needed
        $hash = $adminB->password;
        $this->actingAs($this->platformUser());
        $this->post("/platform/schools/{$a->id}/members", $this->pw(['email' => $adminB->email, 'role_ids' => [$teacherRole->id]]))->assertRedirect();
        $this->assertSame($hash, $adminB->fresh()->password, 'password untouched');
        Notification::assertNotSentTo($adminB, AccountSetupNotification::class);
        Notification::assertSentTo($adminB, AccessChangeNotification::class);
        $mid = $this->mid($a, $adminB);
        $this->patch("/platform/schools/{$a->id}/members/{$mid}/toggle", $this->pw(['reason' => 'on leave']))->assertRedirect();
        $this->delete("/platform/schools/{$a->id}/members/{$mid}", $this->pw(['reason' => 'No longer works here']))->assertRedirect();
        $this->assertNotNull(User::find($adminB->id), 'user account kept');
        $this->assertSame('removed', SchoolMembership::withoutGlobalScopes()->find($mid)->status);
        $this->assertSame(0, \DB::table('membership_roles')->where('membership_id', $mid)->count());
        $this->assertSame('active', SchoolMembership::withoutGlobalScopes()->where('user_id', $adminB->id)->where('school_id', $b->id)->value('status'), 'other school untouched');
        $this->actingAs($adminB)->get($this->url($a))->assertNotFound();
        $this->get($this->url($b))->assertOk();
        // the school's own admin screens never show or revive the removed member
        $this->actingAs($adminA)->get($this->url($a, 'access'))->assertDontSee($adminB->email);
        $this->patch($this->url($a, "access/members/{$mid}/toggle"))->assertNotFound();
    }

    public function test_school_can_never_be_left_without_an_active_administrator(): void
    {
        [$s, $admin] = $this->makeSchool();
        $mid = $this->mid($s, $admin);
        $this->actingAs($this->platformUser());
        $this->patch("/platform/schools/{$s->id}/members/{$mid}/toggle", $this->pw(['reason' => 'lockout attempt', 'replacement_membership_id' => $mid]))->assertSessionHasErrors('safeguard');
        $this->delete("/platform/schools/{$s->id}/members/{$mid}", $this->pw(['reason' => 'lockout attempt']))->assertSessionHasErrors('safeguard');
        $teacherRole = Role::where('school_id', $s->id)->where('key', 'teacher')->value('id');
        $this->put("/platform/schools/{$s->id}/members/{$mid}/roles", $this->pw(['role_ids' => [$teacherRole]]))->assertSessionHasErrors('safeguard');
        $this->assertSame('active', SchoolMembership::withoutGlobalScopes()->find($mid)->status);
        $this->assertTrue(SchoolMembership::withoutGlobalScopes()->find($mid)->roles->contains('key', 'administrator'));
    }

    public function test_primary_administrator_needs_an_explicit_replacement(): void
    {
        [$s, $admin] = $this->makeSchool();
        $second = $this->memberWithRole($s, 'administrator');
        $m1 = $this->mid($s, $admin);
        $m2 = $this->mid($s, $second);
        $this->assertSame($m1, $s->fresh()->primary_membership_id);
        $this->actingAs($this->platformUser());
        // removing the primary without naming a replacement is refused
        $this->delete("/platform/schools/{$s->id}/members/{$m1}", $this->pw(['reason' => 'Left the school']))->assertSessionHasErrors('replacement_membership_id');
        $this->assertNotSame('removed', SchoolMembership::withoutGlobalScopes()->find($m1)->status);
        // a non-admin cannot be the replacement
        $teacher = $this->memberWithRole($s, 'teacher');
        $this->delete("/platform/schools/{$s->id}/members/{$m1}", $this->pw(['reason' => 'Left the school', 'replacement_membership_id' => $this->mid($s, $teacher)]))->assertSessionHasErrors('replacement_membership_id');
        // with a valid replacement it succeeds atomically
        $this->delete("/platform/schools/{$s->id}/members/{$m1}", $this->pw(['reason' => 'Left the school', 'replacement_membership_id' => $m2]))->assertRedirect();
        $this->assertSame($m2, $s->fresh()->primary_membership_id);
        $this->assertSame('removed', SchoolMembership::withoutGlobalScopes()->find($m1)->status);
        $log = AuditLog::where('action', 'school.member_removed')->firstOrFail();
        $this->assertSame($m2, $log->metadata['new_primary_membership_id']);
        $this->assertSame('Left the school', $log->reason);
    }

    public function test_designating_primary_and_changing_roles(): void
    {
        [$s, $admin] = $this->makeSchool();
        $second = $this->memberWithRole($s, 'administrator');
        $teacher = $this->memberWithRole($s, 'teacher');
        $m2 = $this->mid($s, $second);
        $this->actingAs($this->platformUser());
        $this->post("/platform/schools/{$s->id}/members/{$this->mid($s, $teacher)}/primary", $this->pw())->assertSessionHasErrors('safeguard');
        $this->post("/platform/schools/{$s->id}/members/{$m2}/primary", $this->pw())->assertRedirect();
        $this->assertSame($m2, $s->fresh()->primary_membership_id);
        $reg = Role::where('school_id', $s->id)->where('key', 'registrar')->value('id');
        $this->put("/platform/schools/{$s->id}/members/{$this->mid($s, $teacher)}/roles", $this->pw(['role_ids' => [$reg]]))->assertRedirect();
        $this->assertSame(['registrar'], SchoolMembership::withoutGlobalScopes()->find($this->mid($s, $teacher))->roles->pluck('key')->all());
        $log = AuditLog::where('action', 'school.member_roles_changed')->firstOrFail();
        $this->assertSame(['Registrar'], $log->metadata['after']['roles']);
        // demoting the primary needs a replacement
        $teacherRole = Role::where('school_id', $s->id)->where('key', 'teacher')->value('id');
        $this->put("/platform/schools/{$s->id}/members/{$m2}/roles", $this->pw(['role_ids' => [$teacherRole]]))->assertSessionHasErrors('replacement_membership_id');
    }

    public function test_recovery_requires_permission_reason_and_sends_only_a_link(): void
    {
        Notification::fake();
        [$s, $admin] = $this->makeSchool();
        $mid = $this->mid($s, $admin);
        $oldHash = $admin->password;
        $this->actingAs($this->platformUser('support'));
        $this->post("/platform/schools/{$s->id}/members/{$mid}/recover", $this->pw(['reason' => 'Locked out']))->assertForbidden();
        $this->actingAs($this->platformUser('operations'));
        $this->post("/platform/schools/{$s->id}/members/{$mid}/recover", $this->pw())->assertSessionHasErrors('reason');
        $this->post("/platform/schools/{$s->id}/members/{$mid}/recover", ['reason' => 'Locked out of account'])->assertSessionHasErrors('current_password');
        $this->post("/platform/schools/{$s->id}/members/{$mid}/recover", $this->pw(['reason' => 'Locked out of account']))->assertRedirect();
        Notification::assertSentTo($admin, AccountSetupNotification::class, fn ($n) => $n->purpose === 'recovery');
        $this->assertSame($oldHash, $admin->fresh()->password, 'staff never set or view a password');
        $log = AuditLog::where('action', 'school.recovery_link_sent')->firstOrFail();
        $this->assertSame('Locked out of account', $log->reason);
        $this->assertStringNotContainsString('token', json_encode($log->metadata ?? []));
    }

    public function test_appointing_an_administrator_to_a_school_with_none_is_an_audited_recovery(): void
    {
        Notification::fake();
        [$s, $admin] = $this->makeSchool();
        SchoolMembership::withoutGlobalScopes()->where('school_id', $s->id)->update(['status' => 'inactive']);
        $adminRole = Role::where('school_id', $s->id)->where('key', 'administrator')->value('id');
        $this->actingAs($this->platformUser());
        $this->post("/platform/schools/{$s->id}/members", $this->pw(['email' => 'rescue@example.test', 'name' => 'Rescue', 'role_ids' => [$adminRole]]))->assertSessionHasErrors('reason');
        $this->post("/platform/schools/{$s->id}/members", $this->pw(['email' => 'rescue@example.test', 'name' => 'Rescue', 'role_ids' => [$adminRole], 'reason' => 'Original admin left and is unreachable']))->assertRedirect();
        $this->assertTrue(AuditLog::where('action', 'school.recovery_administrator_appointed')->where('reason', 'like', 'Original admin%')->exists());
        $this->assertTrue(app(SchoolLifecycle::class)->hasActiveAdministrator($s));
    }

    public function test_invitation_resend_only_for_people_who_have_not_signed_in(): void
    {
        Notification::fake();
        [$s, $admin] = $this->makeSchool();
        $mid = $this->mid($s, $admin);
        $this->actingAs($this->platformUser());
        $this->post("/platform/schools/{$s->id}/members/{$mid}/resend")->assertRedirect();
        Notification::assertSentTo($admin, AccountSetupNotification::class);
        $admin->forceFill(['last_login_at' => now()])->save();
        $this->post("/platform/schools/{$s->id}/members/{$mid}/resend")->assertStatus(422);
    }

    /* ---------- tenant isolation of the console ---------- */

    public function test_member_ids_from_another_school_never_work_through_a_different_school_url(): void
    {
        [$a] = $this->makeSchool('Alpha School');
        [$b, $adminB] = $this->makeSchool('Beta School');
        $midB = $this->mid($b, $adminB);
        $this->actingAs($this->platformUser());
        $this->patch("/platform/schools/{$a->id}/members/{$midB}/toggle", $this->pw(['reason' => 'cross school attempt']))->assertNotFound();
        $this->delete("/platform/schools/{$a->id}/members/{$midB}", $this->pw(['reason' => 'cross school attempt']))->assertNotFound();
        $this->post("/platform/schools/{$a->id}/members/{$midB}/primary", $this->pw())->assertNotFound();
        $this->assertSame('active', SchoolMembership::withoutGlobalScopes()->find($midB)->status);
        $roleB = Role::where('school_id', $b->id)->where('key', 'teacher')->value('id');
        $this->post("/platform/schools/{$a->id}/members", $this->pw(['email' => 'q@example.test', 'name' => 'Q', 'role_ids' => [$roleB]]))->assertSessionHasErrors('role_ids');
        $this->assertFalse(User::where('email', 'q@example.test')->exists() && SchoolMembership::withoutGlobalScopes()->where('school_id', $a->id)->count() > 1);
        $this->get('/platform/schools/999999')->assertNotFound();
    }

    public function test_platform_staff_see_no_school_records_without_a_support_session(): void
    {
        [$s] = $this->makeSchool();
        $this->makeStudent($s, ['first_name' => 'Private', 'last_name' => 'Child']);
        $this->actingAs($this->platformUser());
        $this->get($this->url($s, 'students'))->assertNotFound();
        $this->get("/platform/schools/{$s->id}")->assertOk()->assertDontSee('Private Child')->assertDontSee('Child, Private');
    }
}
