<?php

namespace App\Services;

use App\Models\Role;
use App\Models\RolePermission;
use App\Models\School;
use App\Models\SchoolMembership;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SchoolProvisioner
{
    /** Create a school with its default roles and an initial administrator membership. */
    public function create(array $data, User $admin, ?User $actor = null): School
    {
        return DB::transaction(function () use ($data, $admin, $actor) {
            $school = new School(collect($data)->only((new School)->getFillable())->all());
            $school->slug = $this->uniqueSlug($data['slug'] ?? $data['name']);
            $school->status = 'active';
            $school->save();

            $school->setGuardianLimit(config('permissions.defaults.guardian_limit'));
            $this->createDefaultRoles($school);

            $this->addMember($school, $admin, ['administrator'], $actor);
            Audit::log('school.created', $school, "School {$school->name} created", [], $school, $actor?->id);

            return $school;
        });
    }

    /** Add (or reactivate) a user's membership in a school and assign roles by key. */
    public function addMember(School $school, User $user, array $roleKeys, ?User $actor = null): SchoolMembership
    {
        $membership = SchoolMembership::withoutGlobalScopes()->where('school_id', $school->id)->where('user_id', $user->id)->first()
            ?? (new SchoolMembership)->forceFill(['school_id' => $school->id, 'user_id' => $user->id]);
        $membership->status = 'active';
        $membership->deactivated_at = null;
        $membership->save();

        $roleIds = Role::withoutGlobalScopes()->where('school_id', $school->id)->whereIn('key', $roleKeys)->pluck('id');
        foreach ($roleIds as $roleId) {
            DB::table('membership_roles')->updateOrInsert(
                ['membership_id' => $membership->id, 'role_id' => $roleId],
                ['school_id' => $school->id, 'assigned_by' => $actor?->id, 'created_at' => now(), 'updated_at' => now()]
            );
        }

        return $membership;
    }

    public function createDefaultRoles(School $school): void
    {
        $catalog = array_keys(config('permissions.catalog'));
        foreach (config('permissions.roles') as $key => $def) {
            $role = (new Role)->forceFill([
                'school_id' => $school->id, 'key' => $key, 'name' => $def['name'], 'description' => $def['description'], 'is_system' => $key === 'administrator',
            ]);
            $role->save();
            $perms = $def['permissions'] === '*' ? $catalog : $def['permissions'];
            foreach ($perms as $p) {
                RolePermission::create(['role_id' => $role->id, 'permission' => $p]);
            }
        }
    }

    public function uniqueSlug(string $base): string
    {
        $slug = Str::slug($base) ?: 'school';
        $candidate = $slug;
        $i = 2;
        while (School::where('slug', $candidate)->exists() || in_array($candidate, ['platform', 'new'], true)) {
            $candidate = $slug.'-'.$i++;
        }

        return $candidate;
    }
}
