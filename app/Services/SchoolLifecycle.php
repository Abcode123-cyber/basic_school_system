<?php

namespace App\Services;

use App\Models\School;
use App\Models\SchoolOnboardingStep;
use App\Models\SchoolStatusHistory;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class SchoolLifecycle
{
    public const LABELS = ['pending_setup' => 'Setup pending', 'active' => 'Active', 'suspended' => 'Suspended', 'archived' => 'Archived'];

    /** @return string[] */
    public static function allowedFrom(string $status): array
    {
        return config('platform.lifecycle')[$status] ?? [];
    }

    /** Actions the UI may offer: [to => [label, requiredPermission, needsReason]] */
    public static function actionsFor(School $school): array
    {
        $out = [];
        foreach (self::allowedFrom($school->status) as $to) {
            $out[$to] = match (true) {
                $to === 'active' && $school->status === 'pending_setup' => ['Activate school', 'schools.lifecycle', false],
                $to === 'active' && $school->status === 'archived' => ['Restore from archive', 'schools.archive', true],
                $to === 'active' => ['Reactivate school', 'schools.lifecycle', false],
                $to === 'suspended' => ['Suspend school', 'schools.lifecycle', true],
                $to === 'archived' => ['Archive school', 'schools.archive', true],
            };
        }

        return $out;
    }

    public function transition(School $school, string $to, User $actor, ?string $reason): School
    {
        $reason = trim((string) $reason) ?: null;
        try {
            return $this->run($school, $to, $actor, $reason);
        } catch (ValidationException|HttpException $e) {
            // Written after the transaction has rolled back, so the refusal is not lost.
            $message = $e instanceof ValidationException ? collect($e->errors())->flatten()->first() : $e->getMessage();
            Audit::platform('school.status_change_failed', $school, null, "{$school->name}: change to {$to} refused", ['refused_because' => $message], $reason,
                $e instanceof ValidationException ? 'failed' : 'denied');
            throw $e;
        }
    }

    private function run(School $school, string $to, User $actor, ?string $reason): School
    {
        return DB::transaction(function () use ($school, $to, $actor, $reason) {
            $fresh = School::whereKey($school->id)->lockForUpdate()->firstOrFail();
            $from = $fresh->status;

            if (! in_array($to, self::allowedFrom($from), true)) {
                throw ValidationException::withMessages(['status' => "Cannot move a school from {$from} to {$to}."]);
            }
            [$label, $perm, $needsReason] = self::actionsFor($fresh)[$to];
            if (! $actor->platformCan($perm)) {
                abort(403, 'You do not have permission for this action.');
            }
            if ($needsReason && ($reason === null || mb_strlen($reason) < 5)) {
                throw ValidationException::withMessages(['reason' => 'Enter a reason (at least 5 characters). It is recorded in the audit log.']);
            }
            if ($to === 'active' && $from === 'pending_setup' && ! $this->hasActiveAdministrator($fresh)) {
                throw ValidationException::withMessages(['status' => 'Assign an active school administrator before activating the school.']);
            }

            $fresh->status = $to;
            match ($to) {
                'active' => [$fresh->activated_at ??= now(), $fresh->suspended_at = null, $fresh->archived_at = null],
                'suspended' => $fresh->suspended_at = now(),
                'archived' => $fresh->archived_at = now(),
            };
            $fresh->save();

            SchoolStatusHistory::create(['school_id' => $fresh->id, 'from_status' => $from, 'to_status' => $to, 'reason' => $reason, 'actor_id' => $actor->id]);
            if ($to === 'active' && $from === 'pending_setup') {
                SchoolOnboardingStep::updateOrCreate(['school_id' => $fresh->id, 'step' => 'activated'], ['status' => 'done', 'completed_at' => now(), 'message' => null]);
            }
            Audit::platform('school.status_changed', $fresh, null, "{$fresh->name}: {$from} → {$to}", ['before' => ['status' => $from], 'after' => ['status' => $to]], $reason);

            return $fresh;
        });
    }

    public function hasActiveAdministrator(School $school): bool
    {
        return DB::table('school_memberships as m')->join('membership_roles as mr', 'mr.membership_id', '=', 'm.id')->join('roles as r', 'r.id', '=', 'mr.role_id')
            ->join('users as u', 'u.id', '=', 'm.user_id')
            ->where('m.school_id', $school->id)->where('m.status', 'active')->where('u.status', 'active')->where('r.key', 'administrator')->exists();
    }
}
