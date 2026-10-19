<?php

namespace App\Services;

use App\Models\AcademicSession;
use App\Models\ClassArm;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentEnrolment;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EnrolmentService
{
    /**
     * Place a student in a class/arm for a session, closing (never deleting) their current placement.
     * Safe to call inside a larger transaction.
     */
    public function place(School $school, Student $student, int $sessionId, int $classId, ?int $armId, string $type, ?User $actor, ?string $reason = null, ?string $date = null): StudentEnrolment
    {
        abort_unless($student->school_id === $school->id, 404);
        [$session, $class, $arm] = $this->resolve($school, $sessionId, $classId, $armId);
        $date = $date ?: now()->toDateString();

        return DB::transaction(function () use ($school, $student, $session, $class, $arm, $type, $actor, $reason, $date) {
            $current = StudentEnrolment::withoutGlobalScopes()->where('student_id', $student->id)->whereNotNull('current_marker')->lockForUpdate()->first();
            if ($current) {
                $current->forceFill(['ends_on' => $date, 'current_marker' => null])->save();
            }
            $enrolment = (new StudentEnrolment)->forceFill([
                'school_id' => $school->id, 'student_id' => $student->id, 'academic_session_id' => $session->id,
                'class_id' => $class->id, 'class_arm_id' => $arm?->id, 'change_type' => $type,
                'starts_on' => $date, 'current_marker' => $student->id, 'reason' => $reason, 'created_by' => $actor?->id,
            ]);
            $enrolment->save();

            return $enrolment;
        });
    }

    /** Close a student's current placement without opening a new one (graduation, withdrawal, etc.). */
    public function endCurrent(Student $student, ?string $date = null): void
    {
        StudentEnrolment::withoutGlobalScopes()->where('student_id', $student->id)->whereNotNull('current_marker')
            ->update(['ends_on' => $date ?: now()->toDateString(), 'current_marker' => null]);
    }

    /** @return array{0:AcademicSession,1:SchoolClass,2:?ClassArm} */
    public function resolve(School $school, int $sessionId, int $classId, ?int $armId): array
    {
        $session = AcademicSession::withoutGlobalScopes()->where('school_id', $school->id)->find($sessionId);
        $class = SchoolClass::withoutGlobalScopes()->where('school_id', $school->id)->find($classId);
        if (! $session || $session->status !== 'active') {
            throw ValidationException::withMessages(['academic_session_id' => 'Choose an active academic session from this school.']);
        }
        if (! $class || $class->status !== 'active') {
            throw ValidationException::withMessages(['class_id' => 'Choose an active class from this school.']);
        }
        $arm = null;
        if ($armId) {
            $arm = ClassArm::withoutGlobalScopes()->where('school_id', $school->id)->where('class_id', $class->id)->find($armId);
            if (! $arm || $arm->status !== 'active') {
                throw ValidationException::withMessages(['class_arm_id' => 'That arm does not belong to the selected class.']);
            }
        }

        return [$session, $class, $arm];
    }

    /**
     * Promote (or repeat/graduate) a set of students atomically. Every student must currently be in $fromClassId.
     * Any failure rolls back the whole batch so no one is left half-moved.
     */
    public function promote(School $school, array $studentIds, int $fromClassId, string $mode, ?int $toSessionId, ?int $toClassId, string $armMode, ?int $armId, User $actor): int
    {
        return DB::transaction(function () use ($school, $studentIds, $fromClassId, $mode, $toSessionId, $toClassId, $armMode, $armId, $actor) {
            $students = Student::withoutGlobalScopes()->where('school_id', $school->id)->whereIn('id', $studentIds)->where('status', 'active')->lockForUpdate()->get();
            if ($students->count() !== count(array_unique($studentIds))) {
                throw ValidationException::withMessages(['student_ids' => 'Some selected students are not active students of this school.']);
            }
            $count = 0;
            foreach ($students as $student) {
                $current = StudentEnrolment::withoutGlobalScopes()->where('student_id', $student->id)->whereNotNull('current_marker')->with('arm')->first();
                if (! $current || $current->class_id !== $fromClassId) {
                    throw ValidationException::withMessages(['student_ids' => "{$student->fullName()} is no longer in the class you selected. Reload the page and try again."]);
                }
                if ($mode === 'graduate') {
                    $this->endCurrent($student);
                    $student->forceFill(['status' => 'graduated'])->save();
                    Audit::log('student.graduated', $student, "{$student->fullName()} graduated", ['from_class_id' => $fromClassId], $school, $actor->id);
                } else {
                    $targetArm = match ($armMode) {
                        'specific' => $armId,
                        'same' => ClassArm::withoutGlobalScopes()->where('class_id', $toClassId)->where('status', 'active')->where('name', $current->arm?->name)->value('id'),
                        default => null,
                    };
                    $type = $mode === 'repeat' ? 'repeat' : 'promotion';
                    $this->place($school, $student, $toSessionId, $toClassId, $targetArm, $type, $actor, null);
                    Audit::log("student.{$type}", $student, "{$student->fullName()} ".($mode === 'repeat' ? 'repeats the class' : 'promoted'), ['from_class_id' => $fromClassId, 'to_class_id' => $toClassId, 'session_id' => $toSessionId], $school, $actor->id);
                }
                $count++;
            }

            return $count;
        });
    }
}
