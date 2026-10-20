<?php

namespace App\Services;

use App\Models\School;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Measurements shown in the platform console. Everything here is queried or measured, never estimated. */
class SchoolInsights
{
    /** Counts for one school (a handful of aggregate queries). */
    public function stats(School $school): array
    {
        $id = $school->id;
        $count = fn (string $table, array $where = []) => DB::table($table)->where('school_id', $id)->where($where)->count();

        return [
            'students_total' => $count('students'),
            'students_active' => $count('students', ['status' => 'active']),
            'students_unplaced' => DB::table('students')->where('school_id', $id)->where('status', 'active')
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('student_enrolments as e')->whereColumn('e.student_id', 'students.id')->whereNotNull('e.current_marker'))->count(),
            'guardians' => $count('guardians'),
            'guardian_links' => $count('student_guardians', ['status' => 'active']),
            'guardian_exceptions' => $count('student_guardians', ['status' => 'active', 'limit_exception' => true]),
            'staff_total' => $count('staff_profiles'),
            'staff_active' => DB::table('staff_employments')->where('school_id', $id)->whereNotNull('current_marker')->where('status', 'active')->count(),
            'members_active' => $count('school_memberships', ['status' => 'active']),
            'sessions' => $count('academic_sessions'),
            'terms' => $count('academic_terms'),
            'classes' => $count('classes'),
            'arms' => $count('class_arms'),
            'subjects' => $count('subjects'),
            'departments' => $count('departments'),
            'custom_fields' => $count('custom_fields', ['is_active' => true]),
            'roles' => $count('roles'),
            'imports_total' => $count('import_batches'),
            'imports_completed' => $count('import_batches', ['status' => 'completed']),
            'imports_with_rejections' => DB::table('import_batches')->where('school_id', $id)->where('status', 'completed')->where('invalid_rows', '>', 0)->count(),
        ];
    }

    /** Readiness checks. 'required' ones decide whether onboarding is complete. */
    public function onboardingChecks(School $school): array
    {
        $id = $school->id;
        $admins = DB::table('school_memberships as m')->join('membership_roles as mr', 'mr.membership_id', '=', 'm.id')->join('roles as r', 'r.id', '=', 'mr.role_id')
            ->join('users as u', 'u.id', '=', 'm.user_id')->where('m.school_id', $id)->where('m.status', 'active')->where('u.status', 'active')->where('r.key', 'administrator')
            ->select('m.id', 'u.last_login_at')->get();
        $primary = $school->primary_membership_id ? $admins->firstWhere('id', $school->primary_membership_id) : null;
        $profileMissing = collect(['address' => 'address', 'phone' => 'phone', 'email' => 'contact email'])->filter(fn ($l, $f) => blank($school->{$f}))->values();
        $has = fn (string $t, array $w = []) => DB::table($t)->where('school_id', $id)->where($w)->exists();
        $adminRoleOk = DB::table('roles')->where('school_id', $id)->where('key', 'administrator')->exists()
            && DB::table('role_permissions')->join('roles', 'roles.id', '=', 'role_permissions.role_id')->where('roles.school_id', $id)->where('roles.key', 'administrator')->count() >= count(config('permissions.catalog'));

        $c = fn (string $key, string $label, bool $ok, string $hint, bool $required = false, ?string $level = null) => compact('key', 'label', 'ok', 'hint', 'required', 'level');

        return [
            $c('admin', 'An active school administrator exists', $admins->isNotEmpty(), 'Invite an administrator from the Access tab.', true),
            $c('primary', 'A primary administrator is designated and active', (bool) $primary, 'Designate one from the Access tab.', true),
            $c('admin_login', 'An administrator has signed in', $admins->contains(fn ($a) => $a->last_login_at !== null), 'The invitation has not been used yet; resend it from the Access tab.'),
            $c('roles', 'Administrator role is intact', $adminRoleOk, 'The Administrator role is missing permissions. Investigate before relying on this school.'),
            $c('profile', 'Profile is complete', $profileMissing->isEmpty(), $profileMissing->isEmpty() ? '' : 'Missing: '.$profileMissing->implode(', ').'.'),
            $c('logo', 'Logo uploaded', filled($school->logo_path), 'Optional — the school can upload one in its settings.'),
            $c('session', 'A current academic session is set', $has('academic_sessions', [['current_marker', '!=', null]]), 'The school must create and select a current session.', true),
            $c('term', 'A current term is set', $has('academic_terms', [['current_marker', '!=', null]]), 'The school must select the current term.'),
            $c('classes', 'Classes are defined', $has('classes'), 'The school must add its classes.', true),
            $c('arms', 'Class arms are defined', $has('class_arms'), 'Arms (A, B…) are optional but usual.'),
            $c('students', 'Students are registered', $has('students'), 'No students yet.'),
            $c('staff', 'Staff records exist', $has('staff_profiles'), 'No staff records yet.'),
        ];
    }

    public function onboardingState(array $checks): string
    {
        return collect($checks)->where('required', true)->every('ok') ? 'complete' : 'incomplete';
    }

    /** Bytes stored by a school in private storage, measured from disk (cached 10 minutes). */
    public function storageBytes(School $school): int
    {
        return Cache::remember("platform.storage.{$school->id}", 600, function () use ($school) {
            $disk = Storage::disk('local');
            $total = 0;
            foreach ($disk->allFiles("schools/{$school->id}") as $file) {
                $total += $disk->size($file);
            }

            return $total;
        });
    }

    public function totalStorageBytes(): int
    {
        return Cache::remember('platform.storage.total', 600, function () {
            $disk = Storage::disk('local');
            $total = 0;
            foreach ($disk->allFiles('schools') as $file) {
                $total += $disk->size($file);
            }

            return $total;
        });
    }

    /** Usage within a period: records created, audit events, most recent sign-in, imports. */
    public function usage(School $school, Carbon $from, Carbon $to): array
    {
        $id = $school->id;
        $between = fn ($q) => $q->whereBetween('created_at', [$from, $to]);
        $members = DB::table('school_memberships as m')->join('users as u', 'u.id', '=', 'm.user_id')->where('m.school_id', $id)->where('m.status', 'active');

        return [
            'students_created' => $between(DB::table('students')->where('school_id', $id))->count(),
            'staff_created' => $between(DB::table('staff_profiles')->where('school_id', $id))->count(),
            'guardians_created' => $between(DB::table('guardians')->where('school_id', $id))->count(),
            'events' => $between(DB::table('audit_logs')->where('school_id', $id)->where('scope', 'school'))->count(),
            'imports' => $between(DB::table('import_batches')->where('school_id', $id))->count(),
            'users_signed_in' => (clone $members)->whereBetween('u.last_login_at', [$from, $to])->count(),
            'last_sign_in' => (clone $members)->max('u.last_login_at'),
            'last_activity' => DB::table('audit_logs')->where('school_id', $id)->where('scope', 'school')->max('created_at'),
        ];
    }

    /** Schools that need a human look. Returns [school, reasons[]] pairs, bounded. */
    public function attention(int $limit = 8): array
    {
        $out = [];
        $add = function ($schools, string $reason) use (&$out) {
            foreach ($schools as $s) {
                $out[$s->id]['school'] = $s;
                $out[$s->id]['reasons'][] = $reason;
            }
        };
        $add(School::where('status', 'suspended')->orderBy('suspended_at')->limit($limit)->get(), 'Suspended');
        $add(School::where('status', 'pending_setup')->where('created_at', '<', now()->subDays(7))->limit($limit)->get(), 'Setup pending for over 7 days');
        $add(School::where('status', 'active')->whereNotExists(fn ($s) => $s->selectRaw('1')->from('school_memberships as m')->join('membership_roles as mr', 'mr.membership_id', '=', 'm.id')
            ->join('roles as r', 'r.id', '=', 'mr.role_id')->whereColumn('m.school_id', 'schools.id')->where('m.status', 'active')->where('r.key', 'administrator'))->limit($limit)->get(), 'No active administrator');
        $add(School::where('status', 'active')->where('created_at', '<', now()->subDays(14))->onboardingIncomplete()->limit($limit)->get(), 'Onboarding incomplete after 14 days');

        return array_slice(array_values($out), 0, $limit);
    }
}
