<?php

namespace Tests\Feature;

use App\Http\Controllers\Platform\SchoolMemberController;
use App\Http\Controllers\StaffRecordsController;
use App\Models\AuditLog;
use App\Models\BackupRecord;
use App\Models\PlatformAnnouncement;
use App\Models\School;
use App\Models\SchoolMembership;
use App\Models\SupportAccessGrant;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\PlatformSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\MakesSchools;
use Tests\TestCase;

class PlatformOperationsTest extends TestCase
{
    use MakesSchools, RefreshDatabase;

    private function stat(string $html, string $label): int
    {
        preg_match('/stat-value">\s*([\d,]+)\s*<\/span><br><span class="stat-label">'.preg_quote($label, '/').'/', $html, $m);
        $this->assertNotEmpty($m, "stat '{$label}' not found");

        return (int) str_replace(',', '', $m[1]);
    }

    /* ---------- dashboard ---------- */

    public function test_dashboard_numbers_match_the_database(): void
    {
        [$a] = $this->makeSchool('Alpha School');
        [$b] = $this->makeSchool('Beta School');
        [$c] = $this->makeSchool('Gamma School');
        $b->forceFill(['status' => 'suspended'])->save();
        $c->forceFill(['status' => 'archived'])->save();
        $d = (new School(['name' => 'Delta']))->forceFill(['slug' => 'delta', 'status' => 'pending_setup']);
        $d->save();
        foreach (range(1, 5) as $i) {
            $this->makeStudent($a);
        }
        $this->makeStudent($b);
        $inactive = $this->makeStudent($b);
        $inactive->forceFill(['status' => 'withdrawn'])->save();
        $this->makeStaff($a);
        $e = $this->makeStaff($b);
        SchoolMemberController::class; // keep autoload warm
        StaffRecordsController::openEmployment($a, $this->makeStaff($a), ['job_title' => 'T', 'employment_type' => 'full_time', 'starts_on' => '2025-01-01'], User::first());
        User::first()->forceFill(['last_login_at' => now()->subDays(2)])->save();

        $owner = $this->platformUser();
        $html = $this->actingAs($owner)->get('/platform/dashboard')->assertOk()->getContent();
        $this->assertSame(4, $this->stat($html, 'Registered schools'));
        $this->assertSame(1, $this->stat($html, 'Active'));
        $this->assertSame(1, $this->stat($html, 'Suspended'));
        $this->assertSame(1, $this->stat($html, 'Setup pending'));
        $this->assertSame(1, $this->stat($html, 'Archived'));
        $this->assertSame(6, $this->stat($html, 'Active students (all schools)'));
        $this->assertSame(1, $this->stat($html, 'Active staff (all schools)'));
        $this->assertSame(User::count(), $this->stat($html, 'Registered users'));
        $this->assertSame(4, $this->stat($html, 'Schools created in period'));
        $this->assertSame(1, $this->stat($html, 'Users last signed in during period'));
        // period filter excludes
        $future = $this->get('/platform/dashboard?from='.now()->addDays(10)->toDateString().'&to='.now()->addDays(20)->toDateString())->getContent();
        $this->assertSame(0, $this->stat($future, 'Schools created in period'));
        $this->assertSame(0, $this->stat($future, 'Users last signed in during period'));
        // warnings are real: mailer is "array" in tests and no backup recorded
        $html = $this->get('/platform/dashboard')->getContent();
        $this->assertStringContainsString('No backup has been recorded', $html);
        $this->assertStringContainsString('written to the log, not delivered', $html);
    }

    public function test_dashboard_attention_list_finds_real_problems(): void
    {
        [$a] = $this->makeSchool('Quiet School');
        $a->forceFill(['status' => 'suspended', 'suspended_at' => now()])->save();
        [$b] = $this->makeSchool('Stalled School');
        $b->forceFill(['status' => 'pending_setup', 'created_at' => now()->subDays(10)])->save();
        SchoolMembership::withoutGlobalScopes()->where('school_id', $b->id)->update(['status' => 'inactive']);
        $this->makeSchool('Fine School');
        $html = $this->actingAs($this->platformUser())->get('/platform/dashboard')->getContent();
        $this->assertStringContainsString('Quiet School', $html);
        $this->assertStringContainsString('Setup pending for over 7 days', $html);
        $this->assertStringContainsString('Stalled School', $html);
        $this->assertStringNotContainsString('Fine School', explode('Recent administrative actions', $html)[0], 'healthy schools are not listed as needing attention');
    }

    /* ---------- audit ---------- */

    public function test_audit_records_cannot_be_modified_or_deleted_and_hold_no_secrets(): void
    {
        [$s, $admin] = $this->makeSchool();
        $this->actingAs($this->platformUser())->post('/platform/users', $this->pw(['email' => 'new.staff@example.test', 'name' => 'New Staff', 'role' => 'auditor']));
        $log = AuditLog::where('action', 'platform.user_added')->firstOrFail();
        $this->expectException(\LogicException::class);
        try {
            $log->update(['summary' => 'tampered']);
        } finally {
            $this->assertNotSame('tampered', $log->fresh()->summary);
            try {
                $log->delete();
            } catch (\LogicException) {
            }
            $this->assertNotNull(AuditLog::find($log->id));
            $blob = json_encode(AuditLog::all()->toArray());
            $this->assertStringNotContainsString('Password12345', $blob);
            $this->assertStringNotContainsString('"password"', strtolower($blob));
            $this->assertStringNotContainsString('remember_token', $blob);
        }
    }

    public function test_audit_log_search_filter_and_isolation_from_school_users(): void
    {
        [$s, $admin] = $this->makeSchool('Alpha School');
        $owner = $this->platformUser();
        $this->actingAs($owner)->post("/platform/schools/{$s->id}/lifecycle", $this->pw(['to' => 'suspended', 'reason' => 'audit visibility test']));
        $this->post("/platform/schools/{$s->id}/lifecycle", $this->pw(['to' => 'active']));
        $this->actingAs($this->platformUser('auditor'))->put('/platform/settings', []); // denied entry
        $this->actingAs($owner);
        $this->get('/platform/audit?scope=platform')->assertOk()->assertSee('school.status_changed')->assertSee('audit visibility test');
        $this->get('/platform/audit?outcome=denied')->assertSee('platform.access_denied')->assertDontSee('school.status_changed');
        $this->get('/platform/audit?school_id='.$s->id.'&action=school.')->assertSee('Alpha School');
        $this->get('/platform/audit?q=visibility')->assertSee('audit visibility test');
        $this->get('/platform/audit?from='.now()->addDay()->toDateString())->assertSee('No matching entries');
        $csv = $this->get('/platform/audit/export?scope=platform')->streamedContent();
        $this->assertStringContainsString('school.status_changed', $csv);
        $this->assertTrue(AuditLog::where('action', 'platform.audit_exported')->exists());
        $this->actingAs($this->platformUser('support'))->get('/platform/audit')->assertForbidden();

        // school users never see platform-scope entries
        $this->makeAcademics($s);
        $this->actingAs($admin)->get($this->url($s, 'audit'))->assertOk()->assertDontSee('audit visibility test')->assertDontSee('school.status_changed');
        $this->get($this->url($s))->assertDontSee('audit visibility test');
        $stu = $this->makeStudent($s);
        $this->get($this->url($s, "students/{$stu->id}"))->assertOk()->assertDontSee('school.status_changed');
    }

    /* ---------- usage ---------- */

    public function test_usage_report_counts_are_per_school_and_exportable(): void
    {
        [$a] = $this->makeSchool('Alpha School');
        [$b] = $this->makeSchool('Beta School');
        foreach (range(1, 3) as $i) {
            $this->makeStudent($a);
        }
        $this->makeStudent($b);
        $this->actingAs($this->platformUser());
        $html = $this->get('/platform/usage')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/Alpha School<\/strong><\/a><div[^>]*>[^<]*<\/div><\/td><td>.*?<\/td>\s*<td>3<\/td>/s', $html);
        $csv = $this->get('/platform/usage/export')->streamedContent();
        $rows = array_map('str_getcsv', array_filter(explode("\n", ltrim($csv, "\xEF\xBB\xBF"))));
        $alpha = collect($rows)->first(fn ($r) => $r[0] === 'Alpha School');
        $beta = collect($rows)->first(fn ($r) => $r[0] === 'Beta School');
        $this->assertSame('3', $alpha[3]);
        $this->assertSame('1', $beta[3]);
        $this->get('/platform/usage?sort=students&dir=desc')->assertOk();
        $this->actingAs($this->platformUser('support'))->get('/platform/usage/export')->assertForbidden();
    }

    public function test_storage_usage_is_measured_from_real_files(): void
    {
        Storage::fake('local');
        [$a] = $this->makeSchool('Alpha School');
        Cache::flush();
        Storage::disk('local')->put("schools/{$a->id}/staff/1/x.pdf", str_repeat('a', 2048));
        $html = $this->actingAs($this->platformUser())->get("/platform/schools/{$a->id}")->getContent();
        $this->assertStringContainsString('2 KB', $html);
    }

    /* ---------- settings ---------- */

    public function test_settings_validate_apply_and_audit_before_after(): void
    {
        $this->actingAs($this->platformUser('operations'))->get('/platform/settings')->assertForbidden();
        $owner = $this->platformUser();
        $this->actingAs($owner);
        $base = ['platform_name' => 'Acme Schools', 'support_email' => 'help@acme.test', 'support_phone' => '0800', 'default_guardian_limit' => 2, 'upload_limit_mb' => 2, 'invitation_expiry_hours' => 24, 'session_lifetime_minutes' => 60, 'audit_retention_days' => 365, 'maintenance_notice' => 'Planned maintenance Sunday 2am'];
        $this->put('/platform/settings', array_merge($base, ['default_guardian_limit' => 99]))->assertSessionHasErrors('default_guardian_limit');
        $this->put('/platform/settings', array_merge($base, ['support_email' => 'nope']))->assertSessionHasErrors('support_email');
        $this->put('/platform/settings', array_merge($base, ['upload_limit_mb' => 5000]))->assertSessionHasErrors('upload_limit_mb');
        $this->put('/platform/settings', $base)->assertRedirect();
        $log = AuditLog::where('action', 'platform.settings_changed')->firstOrFail();
        $this->assertSame(2, $log->metadata['default_guardian_limit']['to']);
        $this->assertSame(4, $log->metadata['default_guardian_limit']['from']);
        $this->assertSame('Acme Schools', app(PlatformSettings::class)->get('platform_name'));
    }

    public function test_settings_really_change_application_behaviour(): void
    {
        Storage::fake('local');
        $owner = $this->platformUser();
        $this->actingAs($owner)->put('/platform/settings', ['platform_name' => 'Acme Schools', 'support_email' => 'help@acme.test', 'support_phone' => '', 'default_guardian_limit' => 2, 'upload_limit_mb' => 1, 'invitation_expiry_hours' => 24, 'session_lifetime_minutes' => 60, 'audit_retention_days' => 0, 'maintenance_notice' => 'Planned maintenance Sunday']);
        // default guardian limit applies to NEW schools only
        [$old] = $this->makeSchool('Old School');
        $this->assertSame(2, $old->guardianLimit());
        $old->setGuardianLimit(4);
        $this->put('/platform/settings', ['platform_name' => 'Acme Schools', 'default_guardian_limit' => 0, 'upload_limit_mb' => 1, 'invitation_expiry_hours' => 24, 'session_lifetime_minutes' => 60, 'audit_retention_days' => 0]);
        [$unl] = $this->makeSchool('Unlimited School');
        $this->assertNull($unl->guardianLimit());
        $this->assertSame(4, $old->fresh()->guardianLimit(), 'existing school keeps its own setting');
        // maintenance notice + name + support contact shown to schools
        $this->put('/platform/settings', ['platform_name' => 'Acme Schools', 'support_email' => 'help@acme.test', 'default_guardian_limit' => 4, 'upload_limit_mb' => 1, 'invitation_expiry_hours' => 24, 'session_lifetime_minutes' => 60, 'audit_retention_days' => 0, 'maintenance_notice' => 'Planned maintenance Sunday']);
        Cache::flush();
        $admin = $old->memberships()->first()->user;
        $this->actingAs($admin)->get($this->url($old))->assertSee('Planned maintenance Sunday')->assertSee('Acme Schools');
        $this->get($this->url($old, 'help'))->assertSee('help@acme.test');
        auth()->logout();
        $this->get('/login')->assertSee('Planned maintenance Sunday');
        // upload limit (1 MB) enforced on staff documents
        $staff = $this->makeStaff($old);
        $this->actingAs($admin)->post($this->url($old, "staff/{$staff->id}/documents"), ['title' => 'Big', 'document_type' => 'other', 'file' => UploadedFile::fake()->create('big.pdf', 1500, 'application/pdf')])->assertSessionHasErrors('file');
        $this->post($this->url($old, "staff/{$staff->id}/documents"), ['title' => 'Small', 'document_type' => 'other', 'file' => UploadedFile::fake()->create('small.pdf', 500, 'application/pdf')])->assertRedirect();
    }

    public function test_audit_prune_honours_retention_and_dry_run(): void
    {
        [$s] = $this->makeSchool();
        \DB::table('audit_logs')->insert(['scope' => 'school', 'action' => 'old.event', 'outcome' => 'success', 'created_at' => now()->subDays(400)]);
        $this->artisan('audit:prune')->expectsOutputToContain('forever')->assertSuccessful();
        $this->assertSame(1, \DB::table('audit_logs')->where('action', 'old.event')->count());
        app(PlatformSettings::class)->set('audit_retention_days', 365);
        $this->artisan('audit:prune --dry-run')->expectsOutputToContain('would be removed')->assertSuccessful();
        $this->assertSame(1, \DB::table('audit_logs')->where('action', 'old.event')->count());
        $this->artisan('audit:prune')->assertSuccessful();
        $this->assertSame(0, \DB::table('audit_logs')->where('action', 'old.event')->count());
        $this->assertTrue(\DB::table('audit_logs')->where('action', 'school.created')->exists(), 'recent records stay');
    }

    /* ---------- announcements ---------- */

    public function test_announcement_lifecycle_targeting_and_windows(): void
    {
        [$a, $adminA] = $this->makeSchool('Alpha School');
        [$b, $adminB] = $this->makeSchool('Beta School');
        $this->actingAs($this->platformUser('support'))->get('/platform/announcements')->assertForbidden();
        $owner = $this->platformUser();
        $this->actingAs($owner);
        $this->post('/platform/announcements', ['title' => 'T', 'body' => 'B', 'severity' => 'info', 'audience' => 'selected'])->assertSessionHasErrors('school_ids');
        $this->post('/platform/announcements', ['title' => 'Only Alpha', 'body' => 'Alpha only message', 'severity' => 'warning', 'audience' => 'selected', 'school_ids' => [$a->id]])->assertRedirect();
        $this->post('/platform/announcements', ['title' => 'Everyone', 'body' => 'Everyone message', 'severity' => 'info', 'audience' => 'all'])->assertRedirect();
        $only = PlatformAnnouncement::where('title', 'Only Alpha')->first();
        $all = PlatformAnnouncement::where('title', 'Everyone')->first();
        $this->actingAs($adminA)->get($this->url($a))->assertDontSee('Alpha only message')->assertDontSee('Everyone message'); // drafts invisible
        $this->actingAs($owner)->post("/platform/announcements/{$only->id}/publish")->assertRedirect();
        $this->post("/platform/announcements/{$all->id}/publish")->assertRedirect();
        $this->actingAs($adminA)->get($this->url($a))->assertSee('Alpha only message')->assertSee('Everyone message');
        $this->actingAs($adminB)->get($this->url($b))->assertDontSee('Alpha only message')->assertSee('Everyone message');
        // scheduled & expired windows
        $all->forceFill(['starts_at' => now()->addDay()])->save();
        $this->actingAs($adminB)->get($this->url($b))->assertDontSee('Everyone message');
        $all->forceFill(['starts_at' => now()->subDays(3), 'ends_at' => now()->subDay()])->save();
        $this->get($this->url($b))->assertDontSee('Everyone message');
        $this->assertSame('expired', $all->fresh()->effectiveState());
        // archive removes
        $this->actingAs($owner)->post("/platform/announcements/{$only->id}/archive");
        $this->actingAs($adminA)->get($this->url($a))->assertDontSee('Alpha only message');
        foreach (['announcement.created', 'announcement.published', 'announcement.archived'] as $act) {
            $this->assertTrue(AuditLog::where('action', $act)->exists(), $act);
        }
    }

    /* ---------- support desk ---------- */

    public function test_support_desk_keeps_internal_notes_internal_and_schools_separate(): void
    {
        [$a, $adminA] = $this->makeSchool('Alpha School');
        [$b, $adminB] = $this->makeSchool('Beta School');
        $teacher = $this->memberWithRole($a, 'teacher');
        $this->actingAs($teacher)->post($this->url($a, 'help'), ['subject' => 'Cannot see my class', 'description' => 'Class list is empty', 'category' => 'problem', 'priority' => 'high'])->assertRedirect();
        $t = SupportTicket::firstOrFail();
        $this->get($this->url($a, 'help'))->assertSee('Cannot see my class');
        $this->actingAs($adminA)->get($this->url($a, 'help'))->assertSee('Cannot see my class'); // school.settings sees all school tickets
        $this->actingAs($adminB)->get($this->url($b, 'help/'.$t->id))->assertNotFound();
        $this->get($this->url($a, 'help/'.$t->id))->assertNotFound(); // no membership in A

        $agent = $this->platformUser('support');
        $this->actingAs($agent)->get('/platform/support')->assertSee('Cannot see my class');
        $this->post("/platform/support/{$t->id}/reply", ['body' => 'We are looking into it', 'kind' => 'message'])->assertRedirect();
        $this->post("/platform/support/{$t->id}/reply", ['body' => 'SECRET internal diagnosis', 'kind' => 'internal_note'])->assertRedirect();
        $this->put("/platform/support/{$t->id}", ['status' => 'resolved', 'priority' => 'high', 'category' => 'problem', 'assigned_to' => $agent->id])->assertSessionHasErrors('resolution');
        $this->put("/platform/support/{$t->id}", ['status' => 'resolved', 'priority' => 'high', 'category' => 'problem', 'assigned_to' => $agent->id, 'resolution' => 'Class had no active arm; arm re-activated'])->assertRedirect();
        $this->get("/platform/support/{$t->id}")->assertSee('SECRET internal diagnosis')->assertSee('Internal note');

        $this->actingAs($teacher)->get($this->url($a, 'help/'.$t->id))->assertOk()->assertSee('We are looking into it')->assertSee('Class had no active arm')->assertDontSee('SECRET internal diagnosis');
        $other = $this->memberWithRole($a, 'teacher');
        $this->actingAs($other)->get($this->url($a, 'help/'.$t->id))->assertNotFound(); // another teacher can't read it
        $this->actingAs($teacher)->post($this->url($a, 'help/'.$t->id.'/reply'), ['body' => 'Still broken'])->assertRedirect();
        $this->assertSame('open', $t->fresh()->status, 'a reply reopens a resolved request');
        $this->assertTrue(AuditLog::where('action', 'support.ticket_updated')->exists());
    }

    /* ---------- support sessions ---------- */

    public function test_support_session_is_purposeful_time_limited_read_only_and_audited(): void
    {
        Storage::fake('local');
        [$a, $adminA] = $this->makeSchool('Alpha School');
        [$b] = $this->makeSchool('Beta School');
        $ac = $this->makeAcademics($a);
        $stu = $this->makeStudent($a, ['first_name' => 'Visible', 'last_name' => 'Pupil']);
        $agent = $this->platformUser('support');
        $this->actingAs($agent);

        $this->post("/platform/schools/{$a->id}/support-session", $this->pw(['purpose' => 'short', 'minutes' => 60]))->assertSessionHasErrors('purpose');
        $this->post("/platform/schools/{$a->id}/support-session", ['purpose' => 'Investigating missing class list', 'minutes' => 60])->assertSessionHasErrors('current_password');
        $this->post("/platform/schools/{$a->id}/support-session", $this->pw(['purpose' => 'Investigating missing class list', 'minutes' => 999]))->assertSessionHasErrors('minutes');
        $this->get($this->url($a, 'students'))->assertNotFound(); // still nothing without a grant

        $this->post("/platform/schools/{$a->id}/support-session", $this->pw(['purpose' => 'Investigating missing class list', 'minutes' => 30]))->assertRedirect($this->url($a));
        // read-only access works
        $this->get($this->url($a, 'students'))->assertOk()->assertSee('Pupil, Visible')->assertSee('Read-only support session');
        $this->get($this->url($a, "students/{$stu->id}"))->assertOk();
        $this->get($this->url($a, 'academics'))->assertOk();
        // never writes
        $this->post($this->url($a, 'students'), ['first_name' => 'X', 'last_name' => 'Y'])->assertForbidden();
        $this->put($this->url($a, "students/{$stu->id}"), ['first_name' => 'Hacked', 'last_name' => 'Y', 'admission_number' => 'Z'])->assertForbidden();
        $this->patch($this->url($a, "students/{$stu->id}/status"), ['status' => 'withdrawn', 'reason' => 'nope'])->assertForbidden();
        $this->assertSame('Visible', $stu->fresh()->first_name);
        // no admin areas, exports, files, imports
        foreach (['access', 'settings', 'audit', 'custom-fields', 'export/students', 'imports', 'staff/create', 'students/create'] as $p) {
            $this->get($this->url($a, $p))->assertForbidden();
        }
        // no gate-level powers beyond the read set
        $this->get($this->url($a, 'staff'))->assertOk();
        // other schools stay closed
        $this->get($this->url($b))->assertNotFound();
        // audited
        $this->assertTrue(AuditLog::where('action', 'support.session_started')->where('school_id', $a->id)->where('reason', 'Investigating missing class list')->exists());
        $this->assertTrue(AuditLog::where('action', 'support.session_used')->exists());
        // school's own users never see support access in their audit trail
        $this->actingAs($adminA)->get($this->url($a, 'audit'))->assertDontSee('support.session');

        // expiry
        $grant = SupportAccessGrant::firstOrFail();
        $grant->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->actingAs($agent)->get($this->url($a, 'students'))->assertNotFound();
        // early end
        $grant2 = SupportAccessGrant::create(['school_id' => $a->id, 'user_id' => $agent->id, 'purpose' => 'second session purpose', 'expires_at' => now()->addHour()]);
        $this->get($this->url($a, 'students'))->assertOk();
        $this->delete("/platform/support-sessions/{$grant2->id}")->assertRedirect();
        $this->get($this->url($a, 'students'))->assertNotFound();
        $this->assertTrue(AuditLog::where('action', 'support.session_ended')->exists());
    }

    public function test_roles_without_support_access_cannot_open_sessions_and_grants_do_not_transfer(): void
    {
        [$a] = $this->makeSchool('Alpha School');
        $aud = $this->platformUser('auditor');
        $this->actingAs($aud)->post("/platform/schools/{$a->id}/support-session", $this->pw(['purpose' => 'Wanting to peek at records', 'minutes' => 30]))->assertForbidden();
        // a grant belonging to someone else gives the auditor nothing, even if one exists
        $agent = $this->platformUser('support');
        SupportAccessGrant::create(['school_id' => $a->id, 'user_id' => $agent->id, 'purpose' => 'valid session purpose', 'expires_at' => now()->addHour()]);
        $this->actingAs($aud)->get($this->url($a, 'students'))->assertNotFound();
        // even a forged grant row for the auditor is ignored because the role lacks support.access
        SupportAccessGrant::create(['school_id' => $a->id, 'user_id' => $aud->id, 'purpose' => 'forged grant row here', 'expires_at' => now()->addHour()]);
        $this->get($this->url($a, 'students'))->assertNotFound();
    }

    /* ---------- health / backups ---------- */

    public function test_health_page_is_truthful(): void
    {
        $this->actingAs($this->platformUser('operations'));
        $html = $this->get('/platform/health')->assertOk()->getContent();
        $this->assertStringContainsString('Cannot verify', $html);
        $this->assertMatchesRegularExpression('/Scheduler \/ cron<\/strong><br><span[^>]*>[^<]*cannot be verified/', $html);
        $this->assertStringContainsString('No successful backup has been recorded', $html);
        $this->assertStringNotContainsString(base_path(), $html, 'no filesystem paths');
        $this->assertStringNotContainsString(config('app.key'), $html);
        // recording a backup updates the status; it states it does not perform backups
        $this->post('/platform/health/backups', ['taken_at' => now()->subHour()->toDateTimeString(), 'kind' => 'full', 'status' => 'success', 'location' => 'cPanel backup'])->assertRedirect()->assertSessionHas('status');
        $html = $this->get('/platform/health')->getContent();
        $this->assertStringContainsString('Last recorded successful backup', $html);
        $this->assertStringContainsString('recorded by a person; not independently verified', $html);
        // a failed backup does not count as a success
        BackupRecord::query()->delete();
        $this->post('/platform/health/backups', ['taken_at' => now()->subHour()->toDateTimeString(), 'kind' => 'full', 'status' => 'failed']);
        $this->assertStringContainsString('No successful backup has been recorded', $this->get('/platform/health')->getContent());
        $this->post('/platform/health/backups', ['taken_at' => now()->addDay()->toDateTimeString(), 'kind' => 'full', 'status' => 'success'])->assertSessionHasErrors('taken_at');
        $this->actingAs($this->platformUser('support'))->post('/platform/health/backups', ['taken_at' => now()->toDateTimeString(), 'kind' => 'full', 'status' => 'success'])->assertForbidden();
    }

    /* ---------- platform users ---------- */

    public function test_platform_user_management_has_safeguards(): void
    {
        Notification::fake();
        [$s, $schoolAdmin] = $this->makeSchool();
        $owner = $this->platformUser();
        $this->actingAs($owner);
        // existing school user becomes platform staff and keeps school membership
        $this->post('/platform/users', $this->pw(['email' => $schoolAdmin->email, 'role' => 'auditor']))->assertRedirect();
        $this->assertSame('auditor', $schoolAdmin->fresh()->platform_role);
        $this->assertSame(1, $schoolAdmin->memberships()->count());
        $this->post('/platform/users', $this->pw(['email' => $schoolAdmin->email, 'role' => 'owner']))->assertSessionHasErrors('email');
        // can't change own role or revoke self; can't remove the last owner
        $this->put("/platform/users/{$owner->id}", $this->pw(['role' => 'auditor']))->assertSessionHasErrors('role');
        $this->delete("/platform/users/{$owner->id}", $this->pw(['reason' => 'testing self revoke']))->assertSessionHasErrors('reason');
        $second = $this->platformUser('owner');
        $this->actingAs($second)->put("/platform/users/{$owner->id}", $this->pw(['role' => 'support']))->assertRedirect(); // allowed: another owner remains (second)
        $this->actingAs($owner->fresh())->put("/platform/users/{$second->id}", $this->pw(['role' => 'support']))->assertForbidden(); // demoted owner lost the permission
        $this->actingAs($second)->put("/platform/users/{$owner->id}", $this->pw(['role' => 'owner']))->assertRedirect();
        $this->put("/platform/users/{$second->id}", $this->pw(['role' => 'auditor']))->assertSessionHasErrors('role'); // self
        // revoke keeps account + memberships
        $this->actingAs($owner->fresh())->delete("/platform/users/{$schoolAdmin->id}", $this->pw(['reason' => 'No longer on the team']))->assertRedirect();
        $fresh = $schoolAdmin->fresh();
        $this->assertNull($fresh->platform_role);
        $this->assertFalse($fresh->is_platform_admin);
        $this->assertSame(1, $fresh->memberships()->count());
        $this->actingAs($fresh)->get('/platform/dashboard')->assertForbidden();
        // last-owner protection when only one owner is left
        $this->actingAs($second)->delete("/platform/users/{$owner->id}", $this->pw(['reason' => 'trying to remove owner']))->assertRedirect(); // two owners: ok
        $this->actingAs($this->platformUser('operations'))->get('/platform/users')->assertForbidden();
        $this->assertTrue(AuditLog::where('action', 'platform.user_revoked')->exists());
    }

    public function test_pages_render_for_the_owner(): void
    {
        [$s] = $this->makeSchool();
        $this->makeAcademics($s);
        $owner = $this->platformUser();
        $this->actingAs($owner);
        foreach (['dashboard', 'schools', 'schools/create', "schools/{$s->id}", "schools/{$s->id}/edit", 'usage', 'audit', 'settings', 'announcements', 'announcements/create', 'support', 'users', 'health'] as $p) {
            $this->get("/platform/{$p}")->assertOk();
        }
        $this->get('/')->assertRedirect('/platform/dashboard');
        $this->get('/platform')->assertRedirect('/platform/dashboard');
    }
}
