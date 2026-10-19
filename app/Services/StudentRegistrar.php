<?php

namespace App\Services;

use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StudentRegistrar
{
    public function __construct(protected EnrolmentService $enrolments) {}

    public const GENDERS = ['Male' => 'Male', 'Female' => 'Female'];

    /** Validation rules for core student fields. */
    public static function rules(School $school, ?Student $ignore = null, bool $admissionRequired = false): array
    {
        return [
            'admission_number' => [$admissionRequired ? 'required' : 'nullable', 'string', 'max:50', Rule::unique('students')->where('school_id', $school->id)->ignore($ignore?->id)],
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'gender' => ['nullable', Rule::in(array_keys(self::GENDERS))],
            'date_of_birth' => ['nullable', 'date', 'before:today', 'after:1950-01-01'],
            'admitted_on' => ['nullable', 'date', 'before_or_equal:today'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
            'address' => ['nullable', 'string', 'max:190'],
            'state_of_origin' => ['nullable', 'string', 'max:100'],
            'religion' => ['nullable', 'string', 'max:50'],
            'medical_notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Create a student and (optionally) their first placement in one transaction.
     *
     * @param  array{academic_session_id:int,class_id:int,class_arm_id:?int}|null  $placement
     */
    public function register(School $school, array $data, ?array $placement, User $actor): Student
    {
        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                return DB::transaction(function () use ($school, $data, $placement, $actor) {
                    $student = new Student(collect($data)->only((new Student)->getFillable())->except('admission_number')->all());
                    $student->school_id = $school->id;
                    $student->admission_number = filled($data['admission_number'] ?? null) ? trim($data['admission_number']) : $this->nextAdmissionNumber($school);
                    $student->admitted_on ??= now()->toDateString();
                    $student->status = 'active';
                    $student->created_by = $actor->id;
                    $student->save();

                    if ($placement) {
                        $this->enrolments->place($school, $student, $placement['academic_session_id'], $placement['class_id'], $placement['class_arm_id'] ?? null, 'admission', $actor);
                    }
                    Audit::log('student.created', $student, "Student {$student->fullName()} ({$student->admission_number}) registered", [], $school, $actor->id);

                    return $student;
                });
            } catch (QueryException $e) {
                if (! $this->isUniqueViolation($e) || filled($data['admission_number'] ?? null)) {
                    if ($this->isUniqueViolation($e)) {
                        throw ValidationException::withMessages(['admission_number' => 'That admission number is already used in this school.']);
                    }
                    throw $e;
                }
                // Generated number raced with another registration: try again with the next one.
            }
        }
        throw ValidationException::withMessages(['admission_number' => 'Could not generate a unique admission number. Please try again.']);
    }

    public function nextAdmissionNumber(School $school): string
    {
        $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', mb_substr($school->short_name ?: $school->name, 0, 3))) ?: 'STU';
        $year = now()->format('y');
        $stem = "{$prefix}/{$year}/";
        $max = Student::withoutGlobalScopes()->where('school_id', $school->id)->where('admission_number', 'like', $stem.'%')->pluck('admission_number')
            ->map(fn ($n) => (int) substr($n, strlen($stem)))->max() ?? 0;

        return $stem.str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        return in_array($e->getCode(), ['23000', '23505', 19], true) || str_contains(strtolower($e->getMessage()), 'unique');
    }
}
