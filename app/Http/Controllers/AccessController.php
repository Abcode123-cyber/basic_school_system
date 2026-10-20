<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\RolePermission;
use App\Models\SchoolMembership;
use App\Models\User;
use App\Services\SchoolProvisioner;
use App\Support\Audit;
use App\Support\CurrentSchool;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Members and roles. Privilege ceiling: nobody can grant, edit or remove a role containing
 * a permission they do not hold themselves, and nobody can change their own access.
 */
class AccessController extends Controller
{
    public function index()
    {
        $school = $this->school();
        $mine = app(CurrentSchool::class)->permissions();

        return view('access.index', [
            'members' => $school->memberships()->where('status', '!=', 'removed')->with(['user', 'roles'])->get()->sortBy(fn ($m) => strtolower($m->user->name)),
            'roles' => $school->roles()->with('permissions')->orderBy('name')->get(),
            'catalog' => config('permissions.catalog'),
            'mine' => $mine,
            'me' => app(CurrentSchool::class)->membership->id,
        ]);
    }

    public function storeMember(Request $request, SchoolProvisioner $provisioner)
    {
        $school = $this->school();
        $existing = User::where('email', (string) $request->input('email'))->first();
        $data = $request->validate([
            'name' => [$existing ? 'nullable' : 'required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190'],
            'password' => [$existing ? 'nullable' : 'required', Password::min(10)->letters()->numbers()],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['integer'],
        ]);
        $roles = $this->assignableRoles($data['roles']);

        if ($existing && SchoolMembership::where('school_id', $school->id)->where('user_id', $existing->id)->where('status', 'active')->exists()) {
            throw ValidationException::withMessages(['email' => 'This person is already an active member of the school.']);
        }

        $membership = DB::transaction(function () use ($data, $existing, $school, $roles, $provisioner, $request) {
            $user = $existing ?? tap(new User(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']]))->save();
            $membership = $provisioner->addMember($school, $user, [], $request->user());
            $this->syncRoles($membership, $roles->pluck('id')->all(), $request->user()->id);

            return $membership;
        });
        Audit::log('access.member_added', $membership, "Member {$membership->user->email} added", ['roles' => $roles->pluck('name')->all()]);

        return redirect()->route('access.index')->with('status', "{$membership->user->name} now has access.");
    }

    public function updateMember(Request $request, int $id)
    {
        $membership = $this->member($id);
        $this->guardNotSelf($membership);
        $data = $request->validate(['roles' => ['required', 'array', 'min:1'], 'roles.*' => ['integer']]);
        $this->assertCanModify($membership);
        $roles = $this->assignableRoles($data['roles']);
        $this->guardLastAdmin($membership, $roles->pluck('key')->all());

        $before = $membership->roles->pluck('name')->all();
        $this->syncRoles($membership, $roles->pluck('id')->all(), $request->user()->id);
        Audit::log('access.roles_changed', $membership, "Roles changed for {$membership->user->email}", ['from' => $before, 'to' => $roles->pluck('name')->all()]);

        return redirect()->route('access.index')->with('status', 'Roles updated.');
    }

    public function toggleMember(int $id)
    {
        $membership = $this->member($id);
        $this->guardNotSelf($membership);
        $this->assertCanModify($membership);

        if ($membership->status === 'active') {
            $this->guardLastAdmin($membership, []);
            $membership->forceFill(['status' => 'inactive', 'deactivated_at' => now()])->save();
            $action = 'access.member_deactivated';
        } else {
            $membership->forceFill(['status' => 'active', 'deactivated_at' => null])->save();
            $action = 'access.member_reactivated';
        }
        Audit::log($action, $membership, "{$membership->user->email} is now {$membership->status}");

        return redirect()->route('access.index')->with('status', "Access for {$membership->user->name} is now {$membership->status}.");
    }

    public function storeRole(Request $request)
    {
        $school = $this->school();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:190'],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['string', Rule::in(array_keys(config('permissions.catalog')))],
        ]);
        $this->assertPermissionsHeld($data['permissions']);
        $key = $this->uniqueRoleKey($data['name']);
        $role = DB::transaction(function () use ($school, $data, $key) {
            $role = $school->roles()->create(['key' => $key, 'name' => $data['name'], 'description' => $data['description'] ?? null]);
            foreach (array_unique($data['permissions']) as $p) {
                RolePermission::create(['role_id' => $role->id, 'permission' => $p]);
            }

            return $role;
        });
        Audit::log('access.role_created', $role, "Role {$role->name} created", ['permissions' => $data['permissions']]);

        return redirect()->to(route('access.index').'#roles')->with('status', "Role {$role->name} created.");
    }

    public function updateRole(Request $request, int $id)
    {
        $role = $this->school()->roles()->with('permissions')->findOrFail($id);
        abort_if($role->is_system, 403, 'The Administrator role cannot be edited.');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:190'],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['string', Rule::in(array_keys(config('permissions.catalog')))],
        ]);
        $mine = app(CurrentSchool::class)->permissions();
        $current = $role->permissionKeys();
        $this->assertPermissionsHeld($current, 'You cannot edit a role that grants permissions you do not hold yourself.');
        // Permissions the editor already holds can be toggled; any beyond their own authority are rejected.
        $this->assertPermissionsHeld(array_diff($data['permissions'], $current));
        $new = array_values(array_unique($data['permissions']));

        DB::transaction(function () use ($role, $data, $new) {
            $role->update(['name' => $data['name'], 'description' => $data['description'] ?? null]);
            RolePermission::where('role_id', $role->id)->whereNotIn('permission', $new)->delete();
            foreach ($new as $p) {
                RolePermission::firstOrCreate(['role_id' => $role->id, 'permission' => $p]);
            }
        });
        Audit::log('access.role_updated', $role, "Role {$role->name} updated", ['from' => $current, 'to' => $new]);

        return redirect()->to(route('access.index').'#roles')->with('status', "Role {$role->name} updated.");
    }

    /* ---------------- helpers ---------------- */

    private function member(int $id): SchoolMembership
    {
        return $this->school()->memberships()->where('status', '!=', 'removed')->with(['user', 'roles.permissions'])->findOrFail($id);
    }

    private function guardNotSelf(SchoolMembership $m): void
    {
        if ($m->id === app(CurrentSchool::class)->membership->id) {
            throw ValidationException::withMessages(['roles' => 'You cannot change your own access. Ask another administrator.']);
        }
    }

    /** The actor may only modify members whose existing permissions are all within the actor's own. */
    private function assertCanModify(SchoolMembership $target): void
    {
        $theirs = $target->roles->flatMap(fn ($r) => $r->permissions->pluck('permission'))->unique()->all();
        if (array_diff($theirs, app(CurrentSchool::class)->permissions())) {
            abort(403, 'This member holds permissions beyond your own, so you cannot change their access.');
        }
    }

    private function assignableRoles(array $ids)
    {
        $roles = $this->school()->roles()->with('permissions')->whereIn('id', $ids)->get();
        if ($roles->count() !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['roles' => 'One of the selected roles does not exist in this school.']);
        }
        foreach ($roles as $role) {
            $this->assertPermissionsHeld($role->permissions->pluck('permission')->all(), "You cannot assign the {$role->name} role because it grants permissions you do not hold.", 'roles');
        }

        return $roles;
    }

    private function assertPermissionsHeld(array $permissions, string $message = 'You cannot grant permissions you do not hold yourself.', string $key = 'permissions'): void
    {
        $missing = array_diff($permissions, app(CurrentSchool::class)->permissions());
        if ($missing) {
            throw ValidationException::withMessages([$key => $message]);
        }
    }

    private function syncRoles(SchoolMembership $m, array $roleIds, int $actorId): void
    {
        DB::table('membership_roles')->where('membership_id', $m->id)->whereNotIn('role_id', $roleIds)->delete();
        foreach ($roleIds as $rid) {
            DB::table('membership_roles')->updateOrInsert(
                ['membership_id' => $m->id, 'role_id' => $rid],
                ['school_id' => $m->school_id, 'assigned_by' => $actorId, 'created_at' => now(), 'updated_at' => now()]
            );
        }
    }

    private function guardLastAdmin(SchoolMembership $target, array $newRoleKeys): void
    {
        if (! $target->roles->contains('key', 'administrator') || in_array('administrator', $newRoleKeys, true)) {
            return;
        }
        $otherAdmins = $this->school()->memberships()->where('status', 'active')->where('id', '!=', $target->id)
            ->whereHas('roles', fn ($q) => $q->where('key', 'administrator'))->count();
        if ($otherAdmins === 0) {
            throw ValidationException::withMessages(['roles' => 'The school must keep at least one active administrator.']);
        }
    }

    private function uniqueRoleKey(string $name): string
    {
        $base = Str::slug($name, '_') ?: 'role';
        $key = $base;
        $i = 2;
        while ($this->school()->roles()->where('key', $key)->exists()) {
            $key = $base.'_'.$i++;
        }

        return $key;
    }
}
