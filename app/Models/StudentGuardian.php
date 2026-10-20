<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentGuardian extends Model
{
    use BelongsToSchool;

    protected $table = 'student_guardians';

    protected $fillable = ['student_id', 'guardian_id', 'relationship', 'is_primary', 'is_emergency_contact', 'can_collect_student', 'status'];

    public const RELATIONSHIPS = ['Father', 'Mother', 'Guardian', 'Stepfather', 'Stepmother', 'Grandparent', 'Uncle', 'Aunt', 'Brother', 'Sister', 'Other'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean', 'is_emergency_contact' => 'boolean', 'can_collect_student' => 'boolean', 'limit_exception' => 'boolean', 'deactivated_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function exceptionGrantor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'exception_by');
    }
}
