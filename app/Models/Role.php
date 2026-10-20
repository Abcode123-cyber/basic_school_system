<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends Model
{
    use BelongsToSchool;

    protected $fillable = ['key', 'name', 'description'];

    public function permissions(): HasMany
    {
        return $this->hasMany(RolePermission::class);
    }

    public function permissionKeys(): array
    {
        return $this->permissions()->pluck('permission')->all();
    }
}
