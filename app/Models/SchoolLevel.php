<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchoolLevel extends Model
{
    use BelongsToSchool;

    protected $table = 'school_levels';

    protected $fillable = ['name', 'sort_order'];

    public function classes(): HasMany { return $this->hasMany(SchoolClass::class); }
}
