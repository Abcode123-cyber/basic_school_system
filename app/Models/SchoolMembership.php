<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class SchoolMembership extends Model
{
    use BelongsToSchool;

    protected $fillable = ['status'];

    protected function casts(): array
    {
        return ['deactivated_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'membership_roles', 'membership_id', 'role_id')
            ->withPivot(['school_id', 'assigned_by'])->withTimestamps();
    }

    /** @return string[] */
    public function permissionKeys(): array
    {
        return RolePermission::query()
            ->whereIn('role_id', Role::withoutGlobalScopes()->where('school_id', $this->school_id)
                ->whereIn('id', \DB::table('membership_roles')->where('membership_id', $this->id)->where('school_id', $this->school_id)->pluck('role_id'))
                ->pluck('id'))
            ->distinct()->pluck('permission')->all();
    }
}
