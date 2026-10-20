<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class StaffProfile extends Model
{
    use BelongsToSchool;

    protected $table = 'staff_profiles';

    protected $fillable = ['staff_number', 'title', 'first_name', 'middle_name', 'last_name', 'gender', 'date_of_birth', 'phone', 'email', 'address', 'state_of_origin', 'marital_status', 'next_of_kin_name', 'next_of_kin_phone'];

    protected function casts(): array
    {
        return ['date_of_birth' => 'date'];
    }

    public function employments(): HasMany
    {
        return $this->hasMany(StaffEmployment::class)->orderByDesc('starts_on')->orderByDesc('id');
    }

    public function currentEmployment(): HasOne
    {
        return $this->hasOne(StaffEmployment::class)->whereNotNull('current_marker');
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(SchoolMembership::class, 'membership_id');
    }

    public function qualifications(): HasMany
    {
        return $this->hasMany(StaffQualification::class)->orderByDesc('year_obtained');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(StaffDocument::class)->latest();
    }

    public function classAssignments(): HasMany
    {
        return $this->hasMany(StaffClassAssignment::class);
    }

    public function subjectAssignments(): HasMany
    {
        return $this->hasMany(StaffSubjectAssignment::class);
    }

    public function customValues(): HasMany
    {
        return $this->hasMany(CustomFieldValue::class);
    }

    public function fullName(): string
    {
        return trim(($this->title ? $this->title.' ' : '').$this->first_name.' '.$this->last_name);
    }

    public function initials(): string
    {
        return mb_strtoupper(mb_substr($this->first_name, 0, 1).mb_substr($this->last_name, 0, 1));
    }
}
