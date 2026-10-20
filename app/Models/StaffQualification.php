<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class StaffQualification extends Model
{
    use BelongsToSchool;

    protected $fillable = ['title', 'institution', 'year_obtained'];
}
