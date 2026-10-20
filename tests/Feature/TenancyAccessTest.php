<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\SchoolMembership;
use App\Models\User;
use App\Services\SchoolProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\MakesSchools;
use Tests\TestCase;

class TenancyAccessTest extends TestCase
{
    use MakesSchools, RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        [$school] = $this->makeSchool();
        $this->get($this->url($school))->assertRedirect('/login');
        $this->get($this->url($school, 'students'))->assertRedirect('/login');
    }

    public function test_member_can_open_their_school_dashboard(): void
    {
        [$school, $admin] = $this->makeSchool();
        $this->actingAs($admin)->get($this->url($school))->assertOk()->assertSee('Alpha School');
    }

    public function test_user_without_membership_gets_404_and_unknown_slug_is_404(): void
    {
        [$a] = $this->makeSchool('Alpha School');
        [$b, $adminB] = $this->makeSchool('Beta School');
        $this->actingAs($adminB)->get($this->url($a))->assertNotFound();
        $this->actingAs($adminB)->get($this->url($a, 'students'))->assertNotFound();
        $this->actingAs($adminB)->get('/schools/does-not-exist')->assertNotFound();
    }

    public function test_changing_slug_in_url_never_grants_access_to_another_school_record(): void
    {
        [$a, $adminA] = $this->makeSchool('Alpha School');
        [$b, $adminB] = $this->makeSchool('Beta School');
        $studentB = $this->makeStudent($b);

        // Admin of A opens B's student id through A's slug: must be a plain 404 (not found in A)
        $this->actingAs($adminA)->get($this->url($a, "students/{$studentB->id}"))->assertNotFound();
        $this->actingAs($adminA)->get($this->url($a, "students/{$studentB->id}/edit"))->assertNotFound();
        $this->actingAs($adminA)->put($this->url($a, "students/{$studentB->id}"), ['first_name' => 'Hacked', 'last_name' => 'X', 'admission_number' => 'ZZ'])->assertNotFound();
        // ...and through B's slug: no membership
        $this->actingAs($adminA)->get($this->url($b, "students/{$studentB->id}"))->assertNotFound();
        $this->assertNotSame('Hacked', $studentB->fresh()->first_name);
    }

    public function test_cross_school_ids_are_not_found_for_every_record_type(): void
    {
        [$a, $adminA] = $this->makeSchool('Alpha School');
        [$b] = $this->makeSchool('Beta School');
        $guardianB = $this->makeGuardian($b);
        $staffB = $this->makeStaff($b);
        $acB = $this->makeAcademics($b);

        $this->actingAs($adminA);
        $this->get($this->url($a, "guardians/{$guardianB->id}"))->assertNotFound();
        $this->get($this->url($a, "guardians/{$guardianB->id}/edit"))->assertNotFound();
        $this->get($this->url($a, "staff/{$staffB->id}"))->assertNotFound();
        $this->put($this->url($a, "academics/classes/{$acB['p1']->id}"), ['name' => 'Hijack', 'sort_order' => 1, 'status' => 'active'])->assertNotFound();
        $this->post($this->url($a, "academics/sessions/{$acB['session']->id}/current"))->assertNotFound();
        $this->assertSame('Primary 1', $acB['p1']->fresh()->name);
    }

    public function test_deactivated_membership_loses_access_to_that_school_only(): void
    {
        [$a, $adminA] = $this->makeSchool('Alpha School');
        [$b] = $this->makeSchool('Beta School');
        $user = $this->memberWithRole($a, 'registrar');
        app(SchoolProvisioner::class)->addMember($b, $user, ['registrar']);

        $this->actingAs($user)->get($this->url($a, 'students'))->assertOk();
        $this->actingAs($adminA)->patch($this->url($a, 'access/members/'.SchoolMembership::where('user_id', $user->id)->where('school_id', $a->id)->value('id').'/toggle'))->assertRedirect();

        $this->actingAs($user)->get($this->url($a, 'students'))->assertForbidden();
        $this->actingAs($user)->get($this->url($b, 'students'))->assertOk();
    }

    public function test_suspended_school_is_inaccessible(): void
    {
        [$school, $admin] = $this->makeSchool();
        $school->forceFill(['status' => 'suspended'])->save();
        $this->actingAs($admin)->get($this->url($school))->assertForbidden();
    }

    public function test_inactive_user_account_cannot_sign_in(): void
    {
        $user = $this->makeUser();
        $user->forceFill(['status' => 'inactive'])->save();
        $this->post('/login', ['email' => $user->email, 'password' => 'Password12345'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_permissions_are_enforced_server_side(): void
    {
        [$school] = $this->makeSchool();
        $teacher = $this->memberWithRole($school, 'teacher');
        $this->actingAs($teacher);
        $this->get($this->url($school, 'students'))->assertOk();
        $this->get($this->url($school, 'students/create'))->assertForbidden();
        $this->post($this->url($school, 'students'), ['first_name' => 'A', 'last_name' => 'B'])->assertForbidden();
        $this->get($this->url($school, 'staff'))->assertForbidden();
        $this->get($this->url($school, 'access'))->assertForbidden();
        $this->get($this->url($school, 'settings'))->assertForbidden();
        $this->get($this->url($school, 'audit'))->assertForbidden();
        $this->get($this->url($school, 'export/students'))->assertForbidden();
        $this->post($this->url($school, 'academics/sessions'), ['name' => 'x', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-01'])->assertForbidden();
    }

    public function test_user_cannot_change_their_own_roles_or_assign_roles_above_their_authority(): void
    {
        [$school, $admin] = $this->makeSchool();
        // A registrar who has been (wrongly) given access.manage via a custom role but nothing else
        $manager = $this->makeUser();
        $role = $school->roles()->create(['key' => 'access_only', 'name' => 'Access only']);
        $role->permissions()->create(['permission' => 'access.manage']);
        $membership = app(SchoolProvisioner::class)->addMember($school, $manager, []);
        \DB::table('membership_roles')->insert(['school_id' => $school->id, 'membership_id' => $membership->id, 'role_id' => $role->id, 'created_at' => now(), 'updated_at' => now()]);

        $adminRole = Role::where('school_id', $school->id)->where('key', 'administrator')->first();
        $this->actingAs($manager);
        // Cannot assign the Administrator role to themselves
        $this->put($this->url($school, "access/members/{$membership->id}"), ['roles' => [$adminRole->id]])->assertSessionHasErrors('roles');
        // Cannot add a new member with the Administrator role
        $other = $this->makeUser();
        $this->post($this->url($school, 'access/members'), ['email' => $other->email, 'roles' => [$adminRole->id]])->assertSessionHasErrors('roles');
        $this->assertFalse(SchoolMembership::where('user_id', $other->id)->exists());
        // Cannot create a role carrying permissions they do not hold
        $this->post($this->url($school, 'access/roles'), ['name' => 'Sneaky', 'permissions' => ['students.view']])->assertSessionHasErrors('permissions');
        $this->assertFalse(Role::where('key', 'sneaky')->exists());
        // Cannot deactivate or modify an administrator (holds permissions beyond their own)
        $adminMembership = SchoolMembership::where('user_id', $admin->id)->first();
        $this->patch($this->url($school, "access/members/{$adminMembership->id}/toggle"))->assertForbidden();
        $this->assertSame('active', $adminMembership->fresh()->status);
    }

    public function test_school_admin_cannot_become_platform_admin_or_reach_platform_routes(): void
    {
        [$school, $admin] = $this->makeSchool();
        $this->actingAs($admin)->get('/platform/schools')->assertForbidden();
        $this->actingAs($admin)->post('/platform/schools', ['name' => 'X', 'admin_name' => 'Y', 'admin_email' => 'y@example.test'])->assertForbidden();
        $this->actingAs($admin)->post($this->url($school, 'access/members'), ['email' => 'z@example.test', 'name' => 'Z', 'password' => 'Password12345', 'roles' => [1], 'is_platform_admin' => 1]);
        $this->assertFalse((bool) $admin->fresh()->is_platform_admin);
        $this->assertFalse(User::where('is_platform_admin', true)->exists());
    }

    public function test_platform_admin_can_create_a_school_but_has_no_automatic_access_to_school_data(): void
    {
        $platform = $this->makeUser();
        $platform->forceFill(['is_platform_admin' => true, 'platform_role' => 'owner'])->save();

        $this->actingAs($platform->fresh())->post('/platform/schools', [
            'submission_id' => (string) Str::uuid(), 'name' => 'Gamma Academy', 'school_type' => 'primary', 'admin_name' => 'Gina', 'admin_email' => 'gina@example.test', 'activate_now' => 1,
        ])->assertRedirect();
        $this->assertDatabaseHas('schools', ['slug' => 'gamma-academy']);
        $this->assertDatabaseHas('roles', ['key' => 'administrator']);

        $this->actingAs($platform)->get('/schools/gamma-academy/students')->assertNotFound();
    }

    public function test_roles_are_school_scoped(): void
    {
        [$a, $adminA] = $this->makeSchool('Alpha School');
        [$b] = $this->makeSchool('Beta School');
        $roleB = Role::where('school_id', $b->id)->where('key', 'registrar')->first();
        $newUser = $this->makeUser();
        $this->actingAs($adminA)->post($this->url($a, 'access/members'), ['email' => $newUser->email, 'roles' => [$roleB->id]])->assertSessionHasErrors('roles');
        $this->assertFalse(SchoolMembership::where('user_id', $newUser->id)->exists());
        $this->actingAs($adminA)->put($this->url($a, "access/roles/{$roleB->id}"), ['name' => 'x', 'permissions' => ['students.view']])->assertNotFound();
    }

    public function test_last_administrator_cannot_be_removed(): void
    {
        [$school, $admin] = $this->makeSchool();
        $second = $this->memberWithRole($school, 'administrator');
        $secondMembership = SchoolMembership::where('user_id', $second->id)->first();
        // second admin deactivates the first (allowed: another active admin remains = themselves)
        $this->actingAs($second)->patch($this->url($school, 'access/members/'.SchoolMembership::where('user_id', $admin->id)->value('id').'/toggle'))->assertRedirect();
        // now the first admin is inactive; the second is the only one and cannot demote... themselves (self-change blocked)
        $this->actingAs($second)->put($this->url($school, "access/members/{$secondMembership->id}"), ['roles' => [Role::where('school_id', $school->id)->where('key', 'teacher')->value('id')]])->assertSessionHasErrors('roles');
    }
}
