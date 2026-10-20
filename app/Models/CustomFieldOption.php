<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class CustomFieldOption extends Model
{
    use BelongsToSchool;

    protected $fillable = ['value', 'sort_order'];
}
