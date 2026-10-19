<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StaffCategory extends Model
{
    use BelongsToSchool;

    protected $table = 'staff_categories';

    protected $fillable = ['name', 'status'];
}
