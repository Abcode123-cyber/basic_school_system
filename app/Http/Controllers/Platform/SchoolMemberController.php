<?php

namespace App\Http\Controllers\Platform;

use App\Models\Role;
use App\Models\School;
use App\Models\SchoolMembership;
use App\Models\User;
use App\Notifications\AccessChangeNotification;
use App\Services\SchoolLifecycle;
use App\Services\SchoolOnboarding;
use App\Services\SchoolProvisioner;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Platform-side access administration for one school. Removing a membership never deletes the user account:
 * the same person may belong to other schools.
 */
class SchoolMemberController extends PlatformController
{
    private function member(School $school, int $mid): SchoolMembership
    {
        return SchoolMembership::withoutGlobalScopes()->where('school_id', $school->id)->where('status', '!=', 'removed')->with(['user', 'roles'])->findOrFail($mid);
    }

    private function isAdmin(SchoolMembership $m): bool
    {
        return $m->status === 'active' && $m->user->status === 'active' && $m->roles->contains('key', 'administrator');
    }

    private function otherActiveAdmins(School $school, SchoolMembership $target)
    {
        return SchoolMembership::withoutGlobalScopes()->where('school_id', $school->id)->where('status', 'active')->where('id', '!=', $target->id)
            ->whereHas('user', fn ($u) => $u->where('status', 'active'))->whereHas('roles', fn ($r) => $r->where('key', 'administrator'))->pluck('id');
    }

    /**
     * Guard before an administrator loses effective admin rights (deactivate, remove, role change).
     * Returns the replacement primary membership id when one is needed, otherwise null.
     */
    private function guardAdminLoss(School $school, SchoolMembership $target, Request $request): ?int
    {
        if (! $this->isAdmin($target)) {
            return null;
        }
        $others = $this->otherActiveAdmins($school, $target);
        if ($others->isEmpty()) {
            throw ValidationException::withMessages(['safeguard' => 'This would leave the school without an active administrator. Invite or appoint another administrator first.']);
        }
        if ($school->primary_membership_id === $target->id) {
            $replacement = (int) $request->input('replacement_membership_id');
            if (! $others->contains($replacement)) {
                throw ValidationException::withMessages(['replacement_membership_id' => 'This person is the primary administrator. Choose another active administrator to take over first.']);
            }

            return $replacement;
        }

        return null;
    }

    private function notify(User $user, string $subject, string $message): void
    {
        try {
            $user->notify(new AccessChangeNotification($subject, $message));
        } catch (\Throwable) {
            // Notification is best-effort; the change itself is already recorded in the audit log.
        }
    }

    public function invite(Request $request, int $id, SchoolProvisioner $provisioner, SchoolOnboarding $onboarding)
    {
        $school = $this->schoolById($id);
        $existing = User::where('email', (string) $request->input('email'))->first();
        $hasAdmin = app(SchoolLifecycle::class)->hasActiveAdministrator($school);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:190'],
            'name' => [$existing ? 'nullable' : 'required', 'string', 'max:150'],
            'role_ids' => ['required', 'array', 'min:1'], 'role_ids.*' => ['integer'],
            'reason' => [$hasAdmin ? 'nullable' : 'required', 'string', 'min:5', 'max:250'],
        ], ['reason.required' => 'This school has no active administrator, so this is an access recovery. Enter the reason it is needed.']);
        if (! $hasAdmin) {
            abort_unless($request->user()->platformCan('recovery.perform'), 403, 'Appointing an administrator to a school with none is an access recovery and needs that permission.');
        }
        $this->confirmPassword($request);
        $roles = Role::withoutGlobalScopes()->where('school_id', $school->id)->whereIn('id', $data['role_ids'])->get();
        if ($roles->count() !== count(array_unique($data['role_ids']))) {
            throw ValidationException::withMessages(['role_ids' => 'Choose roles that belong to this school.']);
        }
        if ($existing && $existing->status !== 'active') {
            throw ValidationException::withMessages(['email' => 'That account is deactivated platform-wide.']);
        }
        if ($existing && SchoolMembership::withoutGlobalScopes()->where('school_id', $school->id)->where('user_id', $existing->id)->where('status', 'active')->exists()) {
            throw ValidationException::withMessages(['email' => 'That person is already an active member of this school.']);
        }

        $membership = DB::transaction(function () use ($school, $data, $existing, $roles, $provisioner, $request) {
            $user = $existing ?? tap(new User(['name' => $data['name'], 'email' => $data['email'], 'password' => Str::random(64)]))->save();
            $m = $provisioner->addMember($school, $user, [], $request->user());
            foreach ($roles as $role) {
                DB::table('membership_roles')->updateOrInsert(['membership_id' => $m->id, 'role_id' => $role->id], ['school_id' => $school->id, 'assigned_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
            }
            if (! $school->primary_membership_id && $roles->contains('key', 'administrator')) {
                $school->forceFill(['primary_membership_id' => $m->id])->save();
            }

            return $m;
        });
        $user = $membership->user()->first();
        Audit::platform($hasAdmin ? 'school.member_added' : 'school.recovery_administrator_appointed', $school, $membership, "{$user->email} given access to {$school->name}", ['roles' => $roles->pluck('name')->all()], $data['reason'] ?? null);

        $msg = 'Access granted.';
        if ($user->last_login_at === null) {
            [, $msg] = $onboarding->deliverInvitation($school, $user, $hasAdmin ? 'invite' : 'recovery');
        } else {
            $this->notify($user, "Access to {$school->name}", "You have been given access to {$school->name} as ".$roles->pluck('name')->implode(', ').'.');
        }

        return redirect()->to(route('platform.schools.show', $school->id).'#access')->with('status', "{$user->name}: {$msg}");
    }

    public function resend(Request $request, int $id, int $mid, SchoolOnboarding $onboarding)
    {
        $school = $this->schoolById($id);
        $m = $this->member($school, $mid);
        abort_if($m->user->last_login_at !== null, 422, 'This person has already signed in. Use access recovery if they cannot get in.');
        [$ok, $msg] = $onboarding->deliverInvitation($school, $m->user);
        Audit::platform('school.invitation_resent', $school, $m, "Invitation resent to {$m->user->email}", [], null, $ok ? 'success' : 'failed');

        return redirect()->to(route('platform.schools.show', $school->id).'#access')->with($ok ? 'status' : 'warning', $msg);
    }

    public function toggle(Request $request, int $id, int $mid)
    {
        $school = $this->schoolById($id);
        $m = $this->member($school, $mid);
        $deactivating = $m->status === 'active';
        $request->validate(['reason' => [$deactivating ? 'required' : 'nullable', 'string', 'min:5', 'max:250']]);
        $this->confirmPassword($request);
        $replacement = $deactivating ? $this->guardAdminLoss($school, $m, $request) : null;

        DB::transaction(function () use ($school, $m, $deactivating, $replacement) {
            $m->forceFill($deactivating ? ['status' => 'inactive', 'deactivated_at' => now()] : ['status' => 'active', 'deactivated_at' => null])->save();
            if ($replacement) {
                $school->forceFill(['primary_membership_id' => $replacement])->save();
            }
        });
        Audit::platform($deactivating ? 'school.member_deactivated' : 'school.member_reactivated', $school, $m, "{$m->user->email} ".($deactivating ? 'deactivated' : 'reactivated').' at '.$school->name,
            $replacement ? ['new_primary_membership_id' => $replacement] : [], $request->input('reason'));
        $this->notify($m->user, "Your access to {$school->name} changed", $deactivating ? "Your access to {$school->name} has been deactivated." : "Your access to {$school->name} has been restored.");

        return redirect()->to(route('platform.schools.show', $school->id).'#access')->with('status', "{$m->user->name}'s access is now ".($deactivating ? 'inactive' : 'active').'.');
    }

    public function remove(Request $request, int $id, int $mid)
    {
        $school = $this->schoolById($id);
        $m = $this->member($school, $mid);
        $request->validate(['reason' => ['required', 'string', 'min:5', 'max:250']]);
        $this->confirmPassword($request);
        $replacement = $this->guardAdminLoss($school, $m, $request);

        DB::transaction(function () use ($school, $m, $replacement) {
            DB::table('membership_roles')->where('membership_id', $m->id)->delete();
            $m->forceFill(['status' => 'removed', 'deactivated_at' => now()])->save(); // the user account itself is untouched
            if ($replacement) {
                $school->forceFill(['primary_membership_id' => $replacement])->save();
            }
        });
        Audit::platform('school.member_removed', $school, $m, "{$m->user->email} removed from {$school->name}", ['user_account_kept' => true] + ($replacement ? ['new_primary_membership_id' => $replacement] : []), $request->input('reason'));
        $this->notify($m->user, "You were removed from {$school->name}", "Your access to {$school->name} has been removed. Your account and any other schools are unaffected.");

        return redirect()->to(route('platform.schools.show', $school->id).'#access')->with('status', "{$m->user->name} was removed from the school. Their account was kept.");
    }

    public function roles(Request $request, int $id, int $mid)
    {
        $school = $this->schoolById($id);
        $m = $this->member($school, $mid);
        $data = $request->validate(['role_ids' => ['required', 'array', 'min:1'], 'role_ids.*' => ['integer'], 'reason' => ['nullable', 'string', 'max:250']]);
        $this->confirmPassword($request);
        $roles = Role::withoutGlobalScopes()->where('school_id', $school->id)->whereIn('id', $data['role_ids'])->get();
        if ($roles->count() !== count(array_unique($data['role_ids']))) {
            throw ValidationException::withMessages(['role_ids' => 'Choose roles that belong to this school.']);
        }
        $replacement = null;
        if ($m->roles->contains('key', 'administrator') && ! $roles->contains('key', 'administrator')) {
            $replacement = $this->guardAdminLoss($school, $m, $request);
        }
        $before = $m->roles->pluck('name')->all();
        DB::transaction(function () use ($school, $m, $roles, $replacement, $request) {
            DB::table('membership_roles')->where('membership_id', $m->id)->whereNotIn('role_id', $roles->pluck('id'))->delete();
            foreach ($roles as $r) {
                DB::table('membership_roles')->updateOrInsert(['membership_id' => $m->id, 'role_id' => $r->id], ['school_id' => $school->id, 'assigned_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
            }
            if ($replacement) {
                $school->forceFill(['primary_membership_id' => $replacement])->save();
            }
        });
        Audit::platform('school.member_roles_changed', $school, $m, "Roles changed for {$m->user->email}", ['before' => ['roles' => $before], 'after' => ['roles' => $roles->pluck('name')->all()]], $data['reason'] ?? null);

        return redirect()->to(route('platform.schools.show', $school->id).'#access')->with('status', 'Roles updated.');
    }

    public function primary(Request $request, int $id, int $mid)
    {
        $school = $this->schoolById($id);
        $m = $this->member($school, $mid);
        $this->confirmPassword($request);
        if (! $this->isAdmin($m)) {
            throw ValidationException::withMessages(['safeguard' => 'The primary administrator must be an active administrator.']);
        }
        $old = $school->primary_membership_id;
        $school->forceFill(['primary_membership_id' => $m->id])->save();
        Audit::platform('school.primary_administrator_changed', $school, $m, "{$m->user->email} is now primary administrator of {$school->name}", ['before' => ['primary_membership_id' => $old], 'after' => ['primary_membership_id' => $m->id]], $request->input('reason'));
        $this->notify($m->user, "You are now primary administrator of {$school->name}", "You have been designated primary administrator of {$school->name}.");

        return redirect()->to(route('platform.schools.show', $school->id).'#access')->with('status', "{$m->user->name} is now the primary administrator.");
    }

    /** Audited recovery: a fresh single-use link to the person's own email. Passwords are never viewed or set by staff. */
    public function recover(Request $request, int $id, int $mid, SchoolOnboarding $onboarding)
    {
        $school = $this->schoolById($id);
        $m = $this->member($school, $mid);
        $request->validate(['reason' => ['required', 'string', 'min:5', 'max:250']]);
        $this->confirmPassword($request);
        $m->user->forceFill(['remember_token' => Str::random(60)])->save(); // ends remembered browser sessions
        [$ok, $msg] = $onboarding->deliverInvitation($school, $m->user, 'recovery');
        Audit::platform('school.recovery_link_sent', $school, $m, "Recovery link sent to {$m->user->email}", [], $request->input('reason'), $ok ? 'success' : 'failed');

        return redirect()->to(route('platform.schools.show', $school->id).'#access')->with($ok ? 'status' : 'warning', $msg);
    }
}
