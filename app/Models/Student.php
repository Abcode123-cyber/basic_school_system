<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Student extends Model
{
    use BelongsToSchool;

    protected $fillable = ['admission_number', 'first_name', 'middle_name', 'last_name', 'gender', 'date_of_birth', 'admitted_on', 'status', 'phone', 'email', 'address', 'state_of_origin', 'religion', 'medical_notes'];

    public const STATUSES = ['active' => 'Active', 'graduated' => 'Graduated', 'withdrawn' => 'Withdrawn', 'transferred_out' => 'Transferred out', 'suspended' => 'Suspended'];

    protected function casts(): array
    {
        return ['date_of_birth' => 'date', 'admitted_on' => 'date'];
    }

    public function enrolments(): HasMany
    {
        return $this->hasMany(StudentEnrolment::class)->orderByDesc('starts_on')->orderByDesc('id');
    }

    public function currentEnrolment(): HasOne
    {
        return $this->hasOne(StudentEnrolment::class)->whereNotNull('current_marker');
    }

    public function guardianLinks(): HasMany
    {
        return $this->hasMany(StudentGuardian::class);
    }

    public function activeGuardianLinks(): HasMany
    {
        return $this->hasMany(StudentGuardian::class)->where('status', 'active');
    }

    public function customValues(): HasMany
    {
        return $this->hasMany(CustomFieldValue::class);
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.($this->middle_name ? $this->middle_name.' ' : '').$this->last_name);
    }

    public function initials(): string
    {
        return mb_strtoupper(mb_substr($this->first_name, 0, 1).mb_substr($this->last_name, 0, 1));
    }
}
