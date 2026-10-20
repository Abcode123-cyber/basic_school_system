<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffEmployment extends Model
{
    use BelongsToSchool;

    protected $table = 'staff_employments';

    protected $fillable = ['department_id', 'staff_category_id', 'job_title', 'employment_type', 'status', 'starts_on', 'ends_on', 'reason'];

    public const STATUSES = ['active' => 'Active', 'suspended' => 'Suspended', 'resigned' => 'Resigned', 'terminated' => 'Terminated', 'retired' => 'Retired'];

    public const TYPES = ['full_time' => 'Full-time', 'part_time' => 'Part-time', 'contract' => 'Contract', 'volunteer' => 'Volunteer'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date'];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(StaffProfile::class, 'staff_profile_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(StaffCategory::class, 'staff_category_id');
    }
}
