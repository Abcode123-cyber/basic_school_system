<?php

namespace App\Services;

use App\Models\AcademicSession;
use App\Models\ClassArm;
use App\Models\Guardian;
use App\Models\ImportBatch;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\User;
use App\Support\Audit;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * CSV student import. Existing students are never overwritten: a clash on admission number
 * (or an identical name + date of birth) rejects that row only.
 */
class StudentImporter
{
    public const MAX_ROWS = 2000;

    public const HEADERS = [
        'admission_number', 'first_name', 'middle_name', 'last_name', 'gender', 'date_of_birth', 'admitted_on', 'phone', 'email', 'address',
        'state_of_origin', 'religion', 'session', 'class', 'arm',
        'guardian1_first_name', 'guardian1_last_name', 'guardian1_phone', 'guardian1_email', 'guardian1_relationship',
        'guardian2_first_name', 'guardian2_last_name', 'guardian2_phone', 'guardian2_email', 'guardian2_relationship',
    ];

    public function __construct(protected StudentRegistrar $registrar, protected GuardianLinker $linker) {}

    /** @return array{0:array,1:array} [headers, rows[rowNumber => assoc]] */
    public function parse(string $absolutePath): array
    {
        $fh = fopen($absolutePath, 'r');
        $first = fgets($fh);
        rewind($fh);
        $delimiter = substr_count((string) $first, ';') > substr_count((string) $first, ',') ? ';' : ',';
        $headers = null;
        $rows = [];
        $line = 0;
        while (($cells = fgetcsv($fh, 0, $delimiter)) !== false) {
            $line++;
            if ($cells === [null] || (count(array_filter($cells, fn ($c) => trim((string) $c) !== '')) === 0)) {
                continue;
            }
            if ($headers === null) {
                $cells[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $cells[0]);
                $headers = array_map(fn ($h) => str_replace([' ', '-'], '_', strtolower(trim((string) $h))), $cells);

                continue;
            }
            $assoc = [];
            foreach ($headers as $i => $h) {
                if ($h !== '') {
                    $assoc[$h] = trim((string) ($cells[$i] ?? ''));
                }
            }
            $rows[$line] = $assoc;
            if (count($rows) > self::MAX_ROWS) {
                fclose($fh);
                throw ValidationException::withMessages(['file' => 'This file has more than '.self::MAX_ROWS.' rows. Split it into smaller files.']);
            }
        }
        fclose($fh);

        return [$headers ?? [], $rows];
    }

    /** Build lookups once per run. */
    public function context(School $school, User $actor): array
    {
        return [
            'school' => $school,
            'classes' => SchoolClass::withoutGlobalScopes()->where('school_id', $school->id)->where('status', 'active')->get()->keyBy(fn ($c) => mb_strtolower($c->name)),
            'arms' => ClassArm::withoutGlobalScopes()->where('school_id', $school->id)->where('status', 'active')->get()->groupBy('class_id'),
            'sessions' => AcademicSession::withoutGlobalScopes()->where('school_id', $school->id)->where('status', 'active')->get()->keyBy(fn ($s) => mb_strtolower($s->name)),
            'currentSession' => $school->currentSession(),
            'limit' => $school->guardianLimit(),
            'canGuardians' => $actor->can('guardians.manage'),
            'existing' => Student::withoutGlobalScopes()->where('school_id', $school->id)->pluck('admission_number')->map(fn ($n) => mb_strtolower($n))->flip()->all(),
            'seen' => [],
            'seenPeople' => [],
        ];
    }

    /** @return array{0:?array,1:array<int,string>} [clean row or null, errors] */
    public function validateRow(array $raw, array &$ctx): array
    {
        $errors = [];
        $school = $ctx['school'];
        $row = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $raw);
        foreach (self::HEADERS as $h) {
            $row[$h] = ($row[$h] ?? '') === '' ? null : $row[$h];
        }
        foreach (['date_of_birth', 'admitted_on'] as $d) {
            if ($row[$d] !== null) {
                $parsed = $this->parseDate($row[$d]);
                if ($parsed === null) {
                    $errors[] = ucfirst(str_replace('_', ' ', $d)).' “'.$row[$d].'” is not a valid date. Use YYYY-MM-DD or DD/MM/YYYY.';
                }
                $row[$d] = $parsed;
            }
        }
        if ($row['gender'] !== null) {
            $g = ucfirst(strtolower($row['gender']));
            $row['gender'] = in_array($g, ['M', 'Male'], true) ? 'Male' : (in_array($g, ['F', 'Female'], true) ? 'Female' : $row['gender']);
        }

        $rules = StudentRegistrar::rules($school);
        $rules['admission_number'] = ['nullable', 'string', 'max:50'];
        $v = Validator::make($row, $rules);
        foreach ($v->errors()->all() as $m) {
            $errors[] = $m;
        }

        $adm = $row['admission_number'] ? mb_strtolower($row['admission_number']) : null;
        if ($adm) {
            if (isset($ctx['existing'][$adm])) {
                $errors[] = "Admission number {$row['admission_number']} already exists in this school. Existing students are never overwritten.";
            } elseif (isset($ctx['seen'][$adm])) {
                $errors[] = "Admission number {$row['admission_number']} appears more than once in this file (first on row {$ctx['seen'][$adm]}).";
            }
        }
        if ($row['first_name'] && $row['last_name'] && $row['date_of_birth'] && ! $errors) {
            $key = mb_strtolower($row['first_name'].'|'.$row['last_name'].'|'.$row['date_of_birth']);
            $dupe = Student::withoutGlobalScopes()->where('school_id', $school->id)->where('first_name', $row['first_name'])->where('last_name', $row['last_name'])->whereDate('date_of_birth', $row['date_of_birth'])->value('admission_number');
            if ($dupe) {
                $errors[] = "A student with the same name and date of birth already exists ({$dupe}). If this is a different child, register them manually.";
            } elseif (isset($ctx['seenPeople'][$key])) {
                $errors[] = "Same name and date of birth as row {$ctx['seenPeople'][$key]} in this file.";
            }
        }

        // Placement
        $row['_placement'] = null;
        if ($row['class'] !== null) {
            $class = $ctx['classes']->get(mb_strtolower($row['class']));
            if (! $class) {
                $errors[] = "Class “{$row['class']}” does not exist in this school (names must match exactly).";
            } else {
                $session = $row['session'] ? $ctx['sessions']->get(mb_strtolower($row['session'])) : $ctx['currentSession'];
                if (! $session) {
                    $errors[] = $row['session'] ? "Session “{$row['session']}” does not exist." : 'No current academic session is set; add a session column or set the current session first.';
                }
                $armId = null;
                if ($row['arm'] !== null) {
                    $arm = ($ctx['arms'][$class->id] ?? collect())->first(fn ($a) => mb_strtolower($a->name) === mb_strtolower($row['arm']));
                    if (! $arm) {
                        $errors[] = "Arm “{$row['arm']}” does not exist in {$class->name}.";
                    }
                    $armId = $arm?->id;
                }
                if ($session && ! $errors) {
                    $row['_placement'] = ['academic_session_id' => $session->id, 'class_id' => $class->id, 'class_arm_id' => $armId];
                }
            }
        } elseif ($row['arm'] !== null) {
            $errors[] = 'An arm was given without a class.';
        }

        // Guardians (up to two slots)
        $row['_guardians'] = [];
        foreach ([1, 2] as $n) {
            $p = "guardian{$n}_";
            $has = collect(['first_name', 'last_name', 'phone', 'email', 'relationship'])->contains(fn ($f) => $row[$p.$f] !== null);
            if (! $has) {
                continue;
            }
            if (! $ctx['canGuardians']) {
                $errors[] = 'You do not have permission to add guardians; remove the guardian columns or ask an administrator.';
                break;
            }
            $gv = Validator::make([
                'first_name' => $row[$p.'first_name'], 'last_name' => $row[$p.'last_name'], 'phone' => $row[$p.'phone'], 'email' => $row[$p.'email'], 'relationship' => $row[$p.'relationship'],
            ], [
                'first_name' => ['required', 'string', 'max:100'], 'last_name' => ['required', 'string', 'max:100'],
                'phone' => ['nullable', 'regex:/^[0-9+\s\-\(\)\.]{6,}$/'], 'email' => ['nullable', 'email'],
                'relationship' => ['required', 'in:'.implode(',', StudentGuardian::RELATIONSHIPS)],
            ], [], ['first_name' => "Guardian {$n} first name", 'last_name' => "Guardian {$n} last name", 'phone' => "Guardian {$n} phone", 'email' => "Guardian {$n} email", 'relationship' => "Guardian {$n} relationship"]);
            foreach ($gv->errors()->all() as $m) {
                $errors[] = $m;
            }
            $row['_guardians'][] = ['first_name' => $row[$p.'first_name'], 'last_name' => $row[$p.'last_name'], 'phone' => $row[$p.'phone'], 'email' => $row[$p.'email'], 'relationship' => $row[$p.'relationship']];
        }
        if ($ctx['limit'] !== null && count($row['_guardians']) > $ctx['limit']) {
            $errors[] = "The school allows at most {$ctx['limit']} active guardians per student; this row has ".count($row['_guardians']).'. Imports cannot make exceptions.';
        }

        return [$errors ? null : $row, $errors];
    }

    /** Remember a valid row so later rows can be checked against it. */
    public function remember(array $row, int $lineNo, array &$ctx): void
    {
        if ($row['admission_number']) {
            $ctx['seen'][mb_strtolower($row['admission_number'])] = $lineNo;
        }
        if ($row['first_name'] && $row['last_name'] && $row['date_of_birth']) {
            $ctx['seenPeople'][mb_strtolower($row['first_name'].'|'.$row['last_name'].'|'.$row['date_of_birth'])] = $lineNo;
        }
    }

    /** Validate every row of a stored file and persist the batch counters and row errors. */
    public function preview(ImportBatch $batch, School $school, User $actor): ImportBatch
    {
        [$headers, $rows] = $this->parse(Storage::disk('local')->path($batch->stored_path));
        $missing = array_diff(['first_name', 'last_name'], $headers);
        if ($missing) {
            throw ValidationException::withMessages(['file' => 'The file is missing required column(s): '.implode(', ', $missing).'. Download the template to see the expected headers.']);
        }
        $ctx = $this->context($school, $actor);
        $valid = 0;
        $invalid = [];
        foreach ($rows as $line => $raw) {
            [$clean, $errors] = $this->validateRow($raw, $ctx);
            if ($clean) {
                $valid++;
                $this->remember($clean, $line, $ctx);
            } else {
                $invalid[] = ['school_id' => $school->id, 'import_batch_id' => $batch->id, 'row_number' => $line, 'errors' => json_encode($errors), 'raw' => json_encode($raw)];
            }
        }
        DB::transaction(function () use ($batch, $rows, $valid, $invalid) {
            $batch->errors()->delete();
            foreach (array_chunk($invalid, 200) as $chunk) {
                DB::table('import_errors')->insert($chunk);
            }
            $batch->forceFill(['total_rows' => count($rows), 'valid_rows' => $valid, 'invalid_rows' => count($invalid)])->save();
        });

        return $batch;
    }

    /** Import the valid rows. Rows are re-validated now; anything that no longer passes is reported, not forced. */
    public function commit(ImportBatch $batch, School $school, User $actor): ImportBatch
    {
        [, $rows] = $this->parse(Storage::disk('local')->path($batch->stored_path));
        $ctx = $this->context($school, $actor);
        $imported = 0;
        $failed = [];

        DB::transaction(function () use ($rows, &$ctx, $school, $actor, &$imported, &$failed) {
            foreach ($rows as $line => $raw) {
                [$clean, $errors] = $this->validateRow($raw, $ctx);
                if (! $clean) {
                    $failed[] = ['row' => $line, 'errors' => $errors, 'raw' => $raw];

                    continue;
                }
                $this->remember($clean, $line, $ctx);
                try {
                    DB::transaction(function () use ($clean, $school, $actor, &$ctx) {
                        $student = $this->registrar->register($school, $clean, $clean['_placement'], $actor);
                        foreach ($clean['_guardians'] as $i => $g) {
                            $guardian = $this->findOrCreateGuardian($school, $g, $actor);
                            $this->linker->link($student, $guardian, ['relationship' => $g['relationship'], 'is_primary' => $i === 0], $actor, false, null);
                        }
                        if ($student->admission_number) {
                            $ctx['existing'][mb_strtolower($student->admission_number)] = true;
                        }
                    });
                    $imported++;
                } catch (ValidationException $e) {
                    $failed[] = ['row' => $line, 'errors' => collect($e->errors())->flatten()->all(), 'raw' => $raw];
                }
            }
        });

        DB::transaction(function () use ($batch, $school, $imported, $failed) {
            $batch->errors()->delete();
            foreach ($failed as $f) {
                DB::table('import_errors')->insert(['school_id' => $school->id, 'import_batch_id' => $batch->id, 'row_number' => $f['row'], 'errors' => json_encode($f['errors']), 'raw' => json_encode($f['raw'])]);
            }
            $batch->forceFill(['status' => 'completed', 'imported_rows' => $imported, 'invalid_rows' => count($failed), 'completed_at' => now()])->save();
        });
        Storage::disk('local')->delete($batch->stored_path);
        Audit::log('import.completed', $batch, "Imported {$imported} ".Str::plural('student', $imported)." from {$batch->original_name}", ['imported' => $imported, 'rejected' => count($failed)], $school, $actor->id);

        return $batch;
    }

    private function findOrCreateGuardian(School $school, array $g, User $actor): Guardian
    {
        $dupe = Guardian::duplicatesFor($school->id, $g['phone'], $g['email'])->first(fn ($x) => mb_strtolower($x->last_name) === mb_strtolower($g['last_name']));
        if ($dupe) {
            return $dupe; // siblings share a guardian
        }
        $guardian = new Guardian(['first_name' => $g['first_name'], 'last_name' => $g['last_name'], 'phone' => $g['phone'], 'email' => $g['email']]);
        $guardian->school_id = $school->id;
        $guardian->created_by = $actor->id;
        $guardian->save();

        return $guardian;
    }

    private function parseDate(string $value): ?string
    {
        foreach (['Y-m-d', 'd/m/Y', 'j/n/Y', 'd-m-Y', 'j-n-Y', 'd.m.Y', 'j M Y', 'd M Y'] as $fmt) {
            try {
                $d = Carbon::createFromFormat('!'.$fmt, $value);
            } catch (\Throwable) {
                continue;
            }
            // Round-trip check rejects overflow such as 31/02/2015 being silently turned into 3 March.
            if ($d && $d->format($fmt) === $value && $d->year >= 1900 && $d->year <= 2100) {
                return $d->toDateString();
            }
        }

        return null;
    }
}
