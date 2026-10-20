<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffClassAssignment extends Model
{
    use BelongsToSchool;

    protected $fillable = ['staff_profile_id', 'academic_session_id', 'class_id', 'class_arm_id', 'role'];

    public function staff(): BelongsTo
    {
        return $this->belongsTo(StaffProfile::class, 'staff_profile_id');
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'academic_session_id');
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function arm(): BelongsTo
    {
        return $this->belongsTo(ClassArm::class, 'class_arm_id');
    }
}
