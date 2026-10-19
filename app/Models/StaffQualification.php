<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StaffQualification extends Model
{
    use BelongsToSchool;

    protected $fillable = ['title', 'institution', 'year_obtained'];
}
