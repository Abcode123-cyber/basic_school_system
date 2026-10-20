<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SchoolOnboardingStep extends Model
{
    public const STEPS = [
        'school_created' => 'School record created',
        'roles_configured' => 'Default roles and settings configured',
        'administrator_assigned' => 'Administrator assigned',
        'invitation_sent' => 'Setup invitation sent to the administrator',
        'activated' => 'School activated',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['completed_at' => 'datetime'];
    }
}
