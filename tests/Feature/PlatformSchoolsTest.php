<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\School;
use App\Models\SchoolMembership;
use App\Models\User;
use App\Notifications\AccountSetupNotification;
use App\Services\Invitations;
use App\Services\PlatformSettings;
use App\Services\SchoolProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Support\MakesSchools;
use Tests\TestCase;

class PlatformSchoolsTest extends TestCase
{
    use MakesSchools, RefreshDatabase;

    private function create(array $over = [])
    {
        return $this->post('/platform/schools', $over + ['submission_id' => (string) Str::uuid(), 'name' => 'Delta School', 'school_type' => 'primary', 'admin_name' => 'Dee Admin', 'admin_email' => 'dee@example.test', 'activate_now' => 1]);
    }

    /* ---------- access ---------- */

    public function test_console_requires_login_and_a_platform_role(): void
    {
        [$s, $admin] = $this->makeSchool();
        $this->get('/platform/dashboard')->assertRedirect('/login');
        $this->get('/platform/schools')->assertRedirect('/login');
        $this->actingAs($admin);
        foreach (['dashboard', 'schools', 'schools/create', 'usage', 'audit', 'settings', 'announcements', 'support', 'users', 'health'] as $p) {
            $this->get("/platform/{$p}")->assertForbidden();
        }
        // a school role carrying every school permission is still not platform staff
        $this->assertTrue($admin->can('students.view') === false, 'no tenant context here, so school gates deny');
        $this->assertFalse($admin->isPlatformStaff());
    }

    public function test_user_flagged_without_a_valid_role_is_not_platform_staff(): void
    {
        $u = $this->makeUser();
        $u->forceFill(['is_platform_admin' => true, 'platform_role' => null])->save();
        $this->actingAs($u->fresh())->get('/platform/dashboard')->assertForbidden();
        $u->forceFill(['platform_role' => 'root'])->save();
        $this->actingAs($u->fresh())->get('/platform/dashboard')->assertForbidden();
    }

    public function test_read_only_auditor_can_view_but_every_write_is_refused_and_logged(): void
    {
        [$s, $admin] = $this->makeSchool();
        $aud = $this->platformUser('auditor');
        $this->actingAs($aud);
        $this->get('/platform/schools')->assertOk()->assertSee($s->name);
        $this->get("/platform/schools/{$s->id}")->assertOk();
        $this->get('/platform/audit')->assertOk();
        $this->get("/platform/schools/{$s->id}/edit")->assertForbidden();
        $this->get('/platform/schools/create')->assertForbidden();
        $this->create(['name' => 'Nope'])->assertForbidden();
        $this->put("/platform/schools/{$s->id}", ['name' => 'Hacked'])->assertForbidden();
        $this->post("/platform/schools/{$s->id}/lifecycle", $this->pw(['to' => 'suspended', 'reason' => 'trying it']))->assertForbidden();
        $this->post("/platform/schools/{$s->id}/members", $this->pw(['email' => 'x@example.test', 'name' => 'X', 'role_ids' => [1]]))->assertForbidden();
        $this->put('/platform/settings', ['platform_name' => 'x'])->assertForbidden();
        $this->post('/platform/users', $this->pw(['email' => 'y@example.test', 'name' => 'Y', 'role' => 'owner']))->assertForbidden();
        $this->post('/platform/health/backups', ['taken_at' => now()->toDateTimeString(), 'kind' => 'full', 'status' => 'success'])->assertForbidden();
        $this->assertSame('active', $s->fresh()->status);
        $this->assertSame('Alpha School', $s->fresh()->name);
        $this->assertGreaterThanOrEqual(5, AuditLog::where('action', 'platform.access_denied')->where('outcome', 'denied')->where('actor_id', $aud->id)->count());
        $this->assertTrue(AuditLog::where('action', 'school.status_change_failed')->where('outcome', 'denied')->exists());
    }

    public function test_operations_and_support_roles_have_least_privilege(): void
    {
        [$s] = $this->makeSchool();
        $this->actingAs($this->platformUser('operations'));
        $this->get('/platform/users')->assertForbidden();
        $this->get('/platform/settings')->assertForbidden();
        $this->get("/platform/schools/{$s->id}/edit")->assertOk();
        $this->actingAs($this->platformUser('support'));
        $this->get('/platform/schools')->assertOk();
        $this->get("/platform/schools/{$s->id}/edit")->assertForbidden();
        $this->get('/platform/audit')->assertForbidden();
        $this->get('/platform/support')->assertOk();
    }

    /* ---------- directory ---------- */

    public function test_directory_search_filter_sort_and_pagination(): void
    {
        foreach (range(1, 24) as $i) {
            $this->makeSchool("School {$i}", "school-{$i}");
        }
        [$odd, $oddAdmin] = $this->makeSchool('Zebra Academy', 'zebra');
        $odd->forceFill(['school_type' => 'secondary', 'city' => 'Kano', 'status' => 'suspended', 'code' => 'ZEB-9'])->save();
        $this->actingAs($this->platformUser());

        $this->get('/platform/schools')->assertOk()->assertSee('Showing 1–20 of 25');
        $this->get('/platform/schools?page=2')->assertOk()->assertSee('Showing 21–25 of 25');
        $this->get('/platform/schools?q=zebra')->assertSee('Zebra Academy')->assertDontSee('School 1<');
        $this->get('/platform/schools?q=ZEB-9')->assertSee('Zebra Academy');
        $this->get('/platform/schools?q=kano')->assertSee('Zebra Academy');
        $this->get('/platform/schools?status=suspended')->assertSee('Zebra Academy')->assertSee('Showing 1–1 of 1');
        $this->get('/platform/schools?type=secondary')->assertSee('Zebra Academy')->assertSee('Showing 1–1 of 1');
        $this->get('/platform/schools?created_from='.now()->addDay()->toDateString())->assertSee('No schools match');
        $this->get('/platform/schools?onboarding=complete')->assertSee('No schools match'); // none has a session and classes
        $this->get('/platform/schools?onboarding=incomplete')->assertSee('Showing 1–20 of 25');
        $first = $this->get('/platform/schools?sort=name&dir=asc')->getContent();
        $this->assertLessThan(strpos($first, 'School 2<'), strpos($first, 'School 1<'));
        $this->get('/platform/schools?sort=name&dir=desc')->assertSee('Zebra Academy');
    }

    public function test_onboarding_filter_matches_real_setup(): void
    {
        [$ready] = $this->makeSchool('Ready School');
        $this->makeAcademics($ready);
        [$notReady] = $this->makeSchool('Bare School');
        $this->actingAs($this->platformUser());
        $this->get('/platform/schools?onboarding=complete')->assertSee('Ready School')->assertDontSee('Bare School');
        $this->get('/platform/schools?onboarding=incomplete')->assertSee('Bare School')->assertDontSee('Ready School');
    }

    public function test_export_excludes_contacts_by_default_is_audited_and_formula_safe(): void
    {
        [$s] = $this->makeSchool('Export School');
        $s->forceFill(['email' => 'secret-contact@example.test', 'phone' => '08000000000', 'name' => '=cmd|calc'])->save();
        $this->actingAs($this->platformUser());
        $csv = $this->get('/platform/schools/export')->assertOk()->streamedContent();
        $this->assertStringNotContainsString('secret-contact@example.test', $csv);
        $this->assertStringNotContainsString('08000000000', $csv);
        $this->assertStringContainsString("'=cmd", $csv);
        $with = $this->get('/platform/schools/export?include_contacts=1')->streamedContent();
        $this->assertStringContainsString('secret-contact@example.test', $with);
        $this->assertTrue(AuditLog::where('action', 'platform.schools_exported')->count() === 2);
        $this->actingAs($this->platformUser('support'))->get('/platform/schools/export')->assertForbidden();
    }

    /* ---------- details ---------- */

    public function test_details_page_shows_real_data(): void
    {
        [$s, $admin] = $this->makeSchool('Detail School');
        $ac = $this->makeAcademics($s);
        $this->makeStudent($s, ['first_name' => 'Real', 'last_name' => 'Student'], ['academic_session_id' => $ac['session']->id, 'class_id' => $ac['p1']->id, 'class_arm_id' => null]);
        $this->makeStudent($s);
        $this->makeStaff($s);
        $this->actingAs($this->platformUser());
        $r = $this->get("/platform/schools/{$s->id}")->assertOk();
        $r->assertSee('Detail School')->assertSee($admin->email)->assertSee('2026/2027')->assertSee('Primary 1');
        $r->assertSeeInOrder(['Active students', '2']);
        foreach (['Overview', 'Identity', 'Administrators', 'Academic configuration', 'Statistics', 'Settings', 'Lifecycle', 'Usage', 'School activity', 'Admin audit', 'Onboarding checks', 'Support'] as $tab) {
            $r->assertSee($tab);
        }
    }

    /* ---------- edit ---------- */

    public function test_edit_updates_validates_uniqueness_and_audits_before_after(): void
    {
        [$a] = $this->makeSchool('Alpha School');
        [$b] = $this->makeSchool('Beta School');
        $owner = $this->platformUser();
        $this->actingAs($owner);
        $payload = fn ($over = []) => $over + ['name' => 'Alpha Renamed', 'slug' => $a->slug, 'code' => $a->code, 'school_type' => 'secondary', 'primary_color' => '#112233', 'timezone' => 'Africa/Lagos', 'primary_membership_id' => $a->primary_membership_id, 'city' => 'Ibadan'];

        $this->put("/platform/schools/{$a->id}", $payload(['slug' => $b->slug]))->assertSessionHasErrors('slug');
        $this->put("/platform/schools/{$a->id}", $payload(['code' => $b->code]))->assertSessionHasErrors('code');
        $this->put("/platform/schools/{$a->id}", $payload(['slug' => 'Bad Slug!']))->assertSessionHasErrors('slug');
        $this->put("/platform/schools/{$a->id}", $payload(['slug' => 'platform']))->assertSessionHasErrors('slug');
        $this->put("/platform/schools/{$a->id}", $payload(['primary_color' => 'red']))->assertSessionHasErrors('primary_color');

        $this->put("/platform/schools/{$a->id}", $payload())->assertRedirect();
        $a->refresh();
        $this->assertSame(['Alpha Renamed', 'secondary', 'Ibadan'], [$a->name, $a->school_type, $a->city]);
        $log = AuditLog::where('action', 'school.updated')->firstOrFail();
        $this->assertSame('platform', $log->scope);
        $this->assertSame($owner->id, $log->actor_id);
        $this->assertSame('owner', $log->actor_role);
        $this->assertSame(['from' => 'Alpha School', 'to' => 'Alpha Renamed'], $log->metadata['name']);
        $this->assertArrayNotHasKey('slug', $log->metadata);
        $this->assertNotNull($log->request_id);
    }

    public function test_code_is_immutable_after_setup_and_slug_change_keeps_old_links_working(): void
    {
        [$a, $adminA] = $this->makeSchool('Alpha School');
        $this->actingAs($this->platformUser());
        $base = ['name' => 'Alpha School', 'school_type' => 'primary', 'primary_color' => '#1f5fbf', 'timezone' => 'Africa/Lagos', 'primary_membership_id' => $a->primary_membership_id];

        $this->put("/platform/schools/{$a->id}", $base + ['slug' => $a->slug, 'code' => 'CHANGED-1'])->assertSessionHasErrors('code');
        $this->put("/platform/schools/{$a->id}", $base + ['slug' => 'alpha-new', 'code' => $a->code])->assertRedirect();
        $this->assertDatabaseHas('school_slug_redirects', ['old_slug' => 'alpha-school', 'school_id' => $a->id]);

        $this->actingAs($adminA)->get('/schools/alpha-school/students?q=x')->assertStatus(301)->assertRedirect('/schools/alpha-new/students?q=x');
        $this->get('/schools/alpha-new')->assertOk();
        // a different user cannot use the redirect to learn anything: still no membership -> 404 after redirect
        $other = $this->makeUser();
        $this->actingAs($other)->get('/schools/alpha-new')->assertNotFound();
        // the old address is reserved
        $this->actingAs($this->platformUser());
        $this->create(['name' => 'Newcomer', 'slug' => 'alpha-school'])->assertSessionHasErrors('slug');
        // setup-pending schools may still change their code
        [$p] = $this->makeSchool('Pending School');
        $p->forceFill(['status' => 'pending_setup'])->save();
        $this->put("/platform/schools/{$p->id}", ['name' => 'Pending School', 'slug' => $p->slug, 'code' => 'PEND-1', 'school_type' => 'primary', 'primary_color' => '#1f5fbf', 'timezone' => 'Africa/Lagos', 'primary_membership_id' => $p->primary_membership_id])->assertRedirect();
        $this->assertSame('PEND-1', $p->fresh()->code);
    }

    public function test_primary_administrator_must_be_an_active_admin_of_that_school(): void
    {
        [$a] = $this->makeSchool('Alpha School');
        [$b] = $this->makeSchool('Beta School');
        $teacher = $this->memberWithRole($a, 'teacher');
        $teacherM = SchoolMembership::where('user_id', $teacher->id)->first();
        $this->actingAs($this->platformUser());
        $base = ['name' => 'Alpha School', 'slug' => $a->slug, 'code' => $a->code, 'school_type' => 'primary', 'primary_color' => '#1f5fbf', 'timezone' => 'Africa/Lagos'];
        $this->put("/platform/schools/{$a->id}", $base + ['primary_membership_id' => $teacherM->id])->assertSessionHasErrors('primary_membership_id');
        $this->put("/platform/schools/{$a->id}", $base + ['primary_membership_id' => $b->primary_membership_id])->assertSessionHasErrors('primary_membership_id');
        $this->put("/platform/schools/{$a->id}", $base + ['primary_membership_id' => null])->assertSessionHasErrors('primary_membership_id');
        $this->assertNotNull($a->fresh()->primary_membership_id);
    }

    /* ---------- create / onboarding ---------- */

    public function test_create_school_provisions_everything_and_emails_a_setup_link_not_a_password(): void
    {
        Notification::fake();
        $this->actingAs($this->platformUser());
        $this->create(['name' => 'Delta School', 'short_name' => 'Delta', 'slug' => 'delta'])->assertRedirect();
        $school = School::where('slug', 'delta')->firstOrFail();
        $this->assertSame('active', $school->status);
        $this->assertMatchesRegularExpression('/^DEL-\d{4}$/', $school->code);
        $this->assertSame(5, $school->roles()->count());
        $this->assertSame(4, $school->guardianLimit());
        $admin = User::where('email', 'dee@example.test')->firstOrFail();
        $this->assertNotNull($school->primary_membership_id);
        $this->assertTrue($school->memberships()->where('user_id', $admin->id)->first()->roles->contains('key', 'administrator'));
        Notification::assertSentTo($admin, AccountSetupNotification::class, function ($n) {
            $mail = $n->toMail(new User(['name' => 'Dee', 'email' => 'dee@example.test']));

            return str_contains(implode(' ', $mail->introLines), 'Delta School') && ! str_contains(strtolower(implode(' ', $mail->introLines)), 'password:');
        });
        $this->assertDatabaseHas('school_onboarding_steps', ['school_id' => $school->id, 'step' => 'invitation_sent', 'status' => 'done']);
        $this->assertDatabaseHas('school_status_histories', ['school_id' => $school->id, 'to_status' => 'active']);
        $log = AuditLog::where('action', 'school.created')->firstOrFail();
        $this->assertStringNotContainsString('password', json_encode($log->metadata));
        // the new account has no usable password: guessing common ones fails
        $this->post('/logout');
        $this->post('/login', ['email' => 'dee@example.test', 'password' => 'Password12345'])->assertSessionHasErrors('email');
    }

    public function test_invitation_link_works_once_and_lets_the_admin_choose_a_password(): void
    {
        Notification::fake();
        $this->actingAs($this->platformUser());
        $this->create(['slug' => 'delta'])->assertRedirect();
        $admin = User::where('email', 'dee@example.test')->firstOrFail();
        $token = null;
        Notification::assertSentTo($admin, AccountSetupNotification::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });
        auth()->logout();
        $this->post('/reset-password', ['token' => $token, 'broker' => 'invitations', 'email' => 'dee@example.test', 'password' => 'BrandNewPass123', 'password_confirmation' => 'BrandNewPass123'])->assertRedirect('/login');
        $this->post('/login', ['email' => 'dee@example.test', 'password' => 'BrandNewPass123'])->assertRedirect();
        $this->assertAuthenticatedAs($admin->fresh());
        $this->post('/logout');
        $this->post('/reset-password', ['token' => $token, 'broker' => 'invitations', 'email' => 'dee@example.test', 'password' => 'AnotherPass12345', 'password_confirmation' => 'AnotherPass12345'])->assertSessionHasErrors('email');
    }

    public function test_setup_pending_school_blocks_its_users_until_activated(): void
    {
        $this->actingAs($this->platformUser());
        $this->create(['slug' => 'delta', 'activate_now' => 0])->assertRedirect();
        $school = School::where('slug', 'delta')->firstOrFail();
        $this->assertSame('pending_setup', $school->status);
        $adminUser = User::where('email', 'dee@example.test')->first();
        $this->actingAs($adminUser)->get('/schools/delta')->assertForbidden()->assertSee('still being set up');
        $this->actingAs($this->platformUser())->post("/platform/schools/{$school->id}/lifecycle", $this->pw(['to' => 'active']))->assertRedirect();
        $this->assertSame('active', $school->fresh()->status);
        $this->actingAs($adminUser)->get('/schools/delta')->assertOk();
        $this->assertDatabaseHas('school_onboarding_steps', ['school_id' => $school->id, 'step' => 'activated', 'status' => 'done']);
    }

    public function test_repeated_submission_does_not_create_a_second_school(): void
    {
        $this->actingAs($this->platformUser());
        $id = (string) Str::uuid();
        $this->create(['submission_id' => $id, 'slug' => 'delta'])->assertRedirect();
        $this->create(['submission_id' => $id, 'slug' => 'delta-2'])->assertRedirect('/platform/schools');
        $this->assertSame(1, School::count());
        $this->create(['slug' => 'delta'])->assertSessionHasErrors('slug'); // same address, new submission
    }

    public function test_mail_failure_leaves_a_working_school_and_a_retryable_failed_step(): void
    {
        $this->app->bind(Invitations::class, fn () => new class(app(PlatformSettings::class)) extends Invitations
        {
            public function send($user, $school = null, string $purpose = 'invite'): void
            {
                throw new \RuntimeException('smtp down');
            }
        });
        $this->actingAs($this->platformUser());
        $this->create(['slug' => 'delta'])->assertRedirect()->assertSessionHas('warning');
        $school = School::where('slug', 'delta')->firstOrFail();
        $this->assertSame('active', $school->status);
        $this->assertNotNull($school->primary_membership_id);
        $this->assertDatabaseHas('school_onboarding_steps', ['school_id' => $school->id, 'step' => 'invitation_sent', 'status' => 'failed']);
        // mail repaired: retry works
        $this->app->forgetInstance(Invitations::class);
        $this->app->bind(Invitations::class, fn () => new Invitations(app(PlatformSettings::class)));
        Notification::fake();
        $this->post("/platform/schools/{$school->id}/retry-invitation")->assertRedirect();
        $this->assertDatabaseHas('school_onboarding_steps', ['school_id' => $school->id, 'step' => 'invitation_sent', 'status' => 'done']);
    }

    public function test_failed_creation_rolls_back_everything(): void
    {
        $this->actingAs($this->platformUser());
        $this->app->bind(SchoolProvisioner::class, fn () => new class extends SchoolProvisioner
        {
            public function createDefaultRoles(School $school): void
            {
                throw new \RuntimeException('boom');
            }
        });
        $this->withoutExceptionHandling();
        try {
            $this->create(['slug' => 'delta']);
            $this->fail('expected failure');
        } catch (\RuntimeException) {
        }
        $this->assertSame(0, School::count());
        $this->assertSame(0, SchoolMembership::count());
        $this->assertSame(0, \DB::table('school_onboarding_steps')->count());
        $this->assertSame(0, AuditLog::where('action', 'school.created')->count());
    }
}
