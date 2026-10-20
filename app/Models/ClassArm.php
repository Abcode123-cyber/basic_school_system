<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassArm extends Model
{
    use BelongsToSchool;

    protected $fillable = ['name', 'status', 'class_id'];

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function label(): string
    {
        return ($this->schoolClass?->name ?? '').' '.$this->name;
    }
}
