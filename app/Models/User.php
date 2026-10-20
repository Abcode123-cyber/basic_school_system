<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    // is_platform_admin and status are deliberately NOT mass assignable.
    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_platform_admin' => 'boolean',
        ];
    }

    /** Platform staff: active account with a platform role. Independent of any school membership. */
    public function isPlatformStaff(): bool
    {
        return $this->is_platform_admin && $this->status === 'active' && isset(config('platform.roles')[$this->platform_role]);
    }

    /** @return string[] */
    public function platformPermissions(): array
    {
        if (! $this->isPlatformStaff()) {
            return [];
        }
        $perms = config('platform.roles')[$this->platform_role]['permissions'];

        return $perms === '*' ? array_keys(config('platform.permissions')) : $perms;
    }

    public function platformCan(string $permission): bool
    {
        return in_array($permission, $this->platformPermissions(), true);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(SchoolMembership::class);
    }
}
