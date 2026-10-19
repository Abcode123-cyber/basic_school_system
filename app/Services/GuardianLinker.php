<?php

namespace App\Services;

use App\Models\Guardian;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class GuardianLinker
{
    /**
     * Link a guardian to a student, enforcing same-school, no-duplicate and the school's active-guardian limit.
     *
     * The student row is locked for the duration of the transaction so concurrent additions for the same
     * student are serialized and cannot both pass the limit check.
     *
     * @param  array{relationship:string,is_primary?:bool,is_emergency_contact?:bool,can_collect_student?:bool}  $attrs
     */
    public function link(Student $student, Guardian $guardian, array $attrs, User $actor, bool $actorMayExceed = false, ?string $exceptionReason = null): StudentGuardian
    {
        return DB::transaction(function () use ($student, $guardian, $attrs, $actor, $actorMayExceed, $exceptionReason) {
            $locked = Student::withoutGlobalScopes()->where('school_id', $student->school_id)->whereKey($student->id)->lockForUpdate()->first();
            if (! $locked || $guardian->school_id !== $locked->school_id) {
                throw ValidationException::withMessages(['guardian_id' => 'That guardian does not belong to this school.']);
            }

            $existing = StudentGuardian::withoutGlobalScopes()->where('student_id', $locked->id)->where('guardian_id', $guardian->id)->lockForUpdate()->first();
            if ($existing && $existing->status === 'active') {
                throw ValidationException::withMessages(['guardian_id' => "{$guardian->fullName()} is already linked to this student."]);
            }

            $school = $locked->school;
            $limit = $school->guardianLimit();
            $activeCount = StudentGuardian::withoutGlobalScopes()->where('student_id', $locked->id)->where('status', 'active')->count();
            $exceeds = $limit !== null && $activeCount >= $limit;
            $exceptionReason = trim((string) $exceptionReason);

            if ($exceeds) {
                if (! $actorMayExceed) {
                    throw ValidationException::withMessages(['guardian_id' => "This student already has the maximum of {$limit} active ".Str::plural('guardian', $limit).'. Deactivate one first, or ask someone with permission to approve an exception.']);
                }
                if ($exceptionReason === '') {
                    throw ValidationException::withMessages(['exception_reason' => "This student already has {$limit} active ".Str::plural('guardian', $limit).'. Enter a reason to record an exception.']);
                }
            }

            $makePrimary = (bool) ($attrs['is_primary'] ?? false) || $activeCount === 0;
            if ($makePrimary) {
                StudentGuardian::withoutGlobalScopes()->where('student_id', $locked->id)->update(['is_primary' => false]);
            }

            $values = [
                'relationship' => $attrs['relationship'],
                'is_primary' => $makePrimary,
                'is_emergency_contact' => (bool) ($attrs['is_emergency_contact'] ?? false),
                'can_collect_student' => (bool) ($attrs['can_collect_student'] ?? false),
                'status' => 'active',
                'deactivated_at' => null,
                'limit_exception' => $exceeds,
                'exception_reason' => $exceeds ? $exceptionReason : null,
                'exception_by' => $exceeds ? $actor->id : null,
                'created_by' => $actor->id,
            ];

            if ($existing) {
                $existing->forceFill($values)->save();
                $link = $existing;
            } else {
                $link = (new StudentGuardian)->forceFill($values + ['school_id' => $locked->school_id, 'student_id' => $locked->id, 'guardian_id' => $guardian->id]);
                $link->save();
            }

            Audit::log('guardian.linked', $link, "{$guardian->fullName()} linked to {$locked->fullName()} as {$link->relationship}", [
                'student_id' => $locked->id, 'guardian_id' => $guardian->id, 'reactivated' => (bool) $existing,
            ], $school, $actor->id);
            if ($exceeds) {
                Audit::log('guardian.limit_exception', $link, "Guardian limit of {$limit} exceeded for {$locked->fullName()}", [
                    'student_id' => $locked->id, 'guardian_id' => $guardian->id, 'limit' => $limit, 'active_before' => $activeCount, 'reason' => $exceptionReason,
                ], $school, $actor->id);
            }

            return $link;
        });
    }

    public function deactivate(StudentGuardian $link, User $actor): void
    {
        DB::transaction(function () use ($link, $actor) {
            $link->forceFill(['status' => 'inactive', 'deactivated_at' => now(), 'is_primary' => false])->save();
            // Keep a primary contact if anyone is still linked.
            $next = StudentGuardian::withoutGlobalScopes()->where('student_id', $link->student_id)->where('status', 'active')->orderBy('id')->first();
            if ($next && ! StudentGuardian::withoutGlobalScopes()->where('student_id', $link->student_id)->where('status', 'active')->where('is_primary', true)->exists()) {
                $next->forceFill(['is_primary' => true])->save();
            }
            Audit::log('guardian.unlinked', $link, 'Guardian link deactivated', ['student_id' => $link->student_id, 'guardian_id' => $link->guardian_id], $link->school, $actor->id);
        });
    }
}
