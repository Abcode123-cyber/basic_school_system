<?php

namespace App\Services;

use App\Models\Role;
use App\Models\RolePermission;
use App\Models\School;
use App\Models\SchoolMembership;
use App\Models\SchoolOnboardingStep;
use App\Models\SchoolSlugRedirect;
use App\Models\SchoolStatusHistory;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SchoolProvisioner
{
    /**
     * Create a school with its default roles and an initial administrator membership (all-or-nothing).
     * $data may include: slug, code, school_type, education_levels, status (active|pending_setup) and any fillable school field.
     */
    public function create(array $data, User $admin, ?User $actor = null): School
    {
        return DB::transaction(function () use ($data, $admin, $actor) {
            $school = new School(collect($data)->only((new School)->getFillable())->all());
            $school->slug = $this->uniqueSlug($data['slug'] ?? $data['name']);
            $school->status = in_array($data['status'] ?? 'active', ['active', 'pending_setup'], true) ? ($data['status'] ?? 'active') : 'active';
            $school->activated_at = $school->status === 'active' ? now() : null;
            $school->save();
            $school->forceFill(['code' => $data['code'] ?? $this->generateCode($school)])->save();

            $limit = app(PlatformSettings::class)->get('default_guardian_limit', config('permissions.defaults.guardian_limit'));
            $school->setGuardianLimit((int) $limit === 0 ? null : (int) $limit);
            $this->createDefaultRoles($school);
            $this->step($school, 'school_created', 'done');
            $this->step($school, 'roles_configured', 'done');

            $membership = $this->addMember($school, $admin, ['administrator'], $actor);
            $school->forceFill(['primary_membership_id' => $membership->id])->save();
            $this->step($school, 'administrator_assigned', 'done');
            $this->step($school, 'invitation_sent', 'pending');
            $this->step($school, 'activated', $school->status === 'active' ? 'done' : 'pending');

            SchoolStatusHistory::create(['school_id' => $school->id, 'from_status' => null, 'to_status' => $school->status, 'reason' => 'School created', 'actor_id' => $actor?->id]);
            Audit::platform('school.created', $school, null, "School {$school->name} created ({$school->code})", ['after' => ['name' => $school->name, 'slug' => $school->slug, 'code' => $school->code, 'status' => $school->status]], null, 'success', $actor?->id);

            return $school;
        });
    }

    public function step(School $school, string $step, string $status, ?string $message = null): void
    {
        SchoolOnboardingStep::updateOrCreate(['school_id' => $school->id, 'step' => $step], [
            'status' => $status, 'message' => $message, 'completed_at' => $status === 'done' ? now() : null,
        ]);
    }

    public function generateCode(School $school): string
    {
        $prefix = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $school->short_name ?: $school->name), 0, 3)) ?: 'SCH';
        $code = $prefix.'-'.str_pad((string) $school->id, 4, '0', STR_PAD_LEFT);
        while (School::where('code', $code)->where('id', '!=', $school->id)->exists()) {
            $code .= 'X';
        }

        return $code;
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
        while (School::where('slug', $candidate)->exists() || SchoolSlugRedirect::where('old_slug', $candidate)->exists() || in_array($candidate, ['platform', 'new'], true)) {
            $candidate = $slug.'-'.$i++;
        }

        return $candidate;
    }
}
