<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\School;
use Illuminate\Database\Eloquent\Model;

class Audit
{
    /**
     * Append a school-scope audit record. Never pass secrets or full request payloads in $metadata.
     */
    public static function log(string $action, ?Model $target = null, ?string $summary = null, array $metadata = [], ?School $school = null, $actorId = null): AuditLog
    {
        $school ??= app(CurrentSchool::class)->school;

        return self::write('school', $action, $target, $summary, $metadata, $school, $actorId, null, 'success');
    }

    /**
     * Append a platform-scope audit record (visible only in the platform console, never to school users).
     *
     * @param  array{before?:array,after?:array}|array  $metadata
     */
    public static function platform(string $action, ?School $school = null, ?Model $target = null, ?string $summary = null, array $metadata = [], ?string $reason = null, string $outcome = 'success', $actorId = null): AuditLog
    {
        return self::write('platform', $action, $target ?? $school, $summary, $metadata, $school, $actorId, $reason, $outcome);
    }

    private static function write(string $scope, string $action, ?Model $target, ?string $summary, array $metadata, ?School $school, $actorId, ?string $reason, string $outcome): AuditLog
    {
        $user = auth()->user();
        $request = request();

        return AuditLog::create([
            'scope' => $scope,
            'school_id' => $school?->id,
            'actor_id' => $actorId ?? $user?->id,
            'actor_role' => $scope === 'platform' ? $user?->platform_role : null,
            'action' => $action,
            'outcome' => $outcome,
            'target_type' => $target ? class_basename($target) : null,
            'target_id' => $target?->getKey(),
            'summary' => $summary,
            'reason' => $reason,
            'metadata' => $metadata ?: null,
            'ip_address' => $request?->ip(),
            'request_id' => $request?->attributes->get('request_id'),
        ]);
    }

    /** Before/after pairs for the fields that actually changed. Passwords/tokens are never included. */
    public static function diff(array $before, array $after): array
    {
        $changes = [];
        foreach ($after as $k => $v) {
            if (in_array($k, ['password', 'remember_token', 'token'], true)) {
                continue;
            }
            if (($before[$k] ?? null) != $v) {
                $changes[$k] = ['from' => $before[$k] ?? null, 'to' => $v];
            }
        }

        return $changes;
    }
}
