<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\School;
use Illuminate\Database\Eloquent\Model;

class Audit
{
    /**
     * Append an audit record. Never pass secrets or full request payloads in $metadata.
     */
    public static function log(string $action, ?Model $target = null, ?string $summary = null, array $metadata = [], ?School $school = null, $actorId = null): AuditLog
    {
        $school ??= app(CurrentSchool::class)->school;

        return AuditLog::create([
            'school_id' => $school?->id,
            'actor_id' => $actorId ?? auth()->id(),
            'action' => $action,
            'target_type' => $target ? class_basename($target) : null,
            'target_id' => $target?->getKey(),
            'summary' => $summary,
            'metadata' => $metadata ?: null,
            'ip_address' => request()?->ip(),
        ]);
    }
}
