<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StaffSubjectAssignment extends Model
{
    use BelongsToSchool;

    protected $fillable = ['staff_profile_id', 'academic_session_id', 'subject_id', 'class_id'];

    public function subject(): BelongsTo { return $this->belongsTo(Subject::class); }
    public function session(): BelongsTo { return $this->belongsTo(AcademicSession::class, 'academic_session_id'); }
    public function schoolClass(): BelongsTo { return $this->belongsTo(SchoolClass::class, 'class_id'); }
}
