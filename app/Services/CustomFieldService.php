<?php

namespace App\Services;

use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\School;
use App\Models\StaffProfile;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class CustomFieldService
{
    public const TYPES = [
        'text' => 'Short text', 'textarea' => 'Long text', 'number' => 'Number', 'date' => 'Date',
        'select' => 'Dropdown', 'multiselect' => 'Multi-select', 'checkbox' => 'Checkbox (yes/no)', 'file' => 'File upload (private)',
    ];

    /** Active sections with their active fields, for entering data. */
    public function sections(School $school, string $profileType): Collection
    {
        return $school->customSections()->where('profile_type', $profileType)->where('is_active', true)
            ->with(['fields' => fn ($q) => $q->where('is_active', true)->with('options')])
            ->orderBy('sort_order')->orderBy('id')->get()->filter(fn ($s) => $s->fields->isNotEmpty())->values();
    }

    public function fields(School $school, string $profileType): Collection
    {
        return $school->customFields()->where('profile_type', $profileType)->where('is_active', true)->with('options')->get();
    }

    /** Validation rules keyed by "cf.{id}" for this school's active fields only. */
    public function rules(Collection $fields): array
    {
        $rules = [];
        foreach ($fields as $f) {
            $key = "cf.{$f->id}";
            $req = $f->is_required ? ['required'] : ['nullable'];
            $allowed = $f->options->pluck('value')->all();
            switch ($f->type) {
                case 'text': $rules[$key] = [...$req, 'string', 'max:255'];
                    break;
                case 'textarea': $rules[$key] = [...$req, 'string', 'max:5000'];
                    break;
                case 'number': $rules[$key] = [...$req, 'numeric', 'between:-9999999999999,9999999999999'];
                    break;
                case 'date': $rules[$key] = [...$req, 'date'];
                    break;
                case 'select': $rules[$key] = [...$req, Rule::in($allowed)];
                    break;
                case 'multiselect':
                    $rules[$key] = [...$req, 'array'];
                    $rules["{$key}.*"] = [Rule::in($allowed)];
                    break;
                case 'checkbox': $rules[$key] = $f->is_required ? ['accepted'] : ['nullable', 'boolean'];
                    break;
                case 'file': $rules[$key] = [...($f->is_required ? [] : ['nullable']), 'file', 'max:'.app(PlatformSettings::class)->uploadLimitKb(), 'mimes:pdf,jpg,jpeg,png,doc,docx'];
                    break;
            }
        }

        return $rules;
    }

    public function attributeNames(Collection $fields): array
    {
        return $fields->mapWithKeys(fn ($f) => ["cf.{$f->id}" => $f->label, "cf.{$f->id}.*" => $f->label])->all();
    }

    /** Rules that must account for an already-stored file (required file satisfied by existing upload). */
    public function adjustForExisting(array $rules, Collection $fields, $profile): array
    {
        if (! $profile) {
            return $rules;
        }
        $have = $this->valueQuery($profile)->whereIn('custom_field_id', $fields->where('type', 'file')->pluck('id'))->pluck('value_text', 'custom_field_id');
        foreach ($fields->where('type', 'file') as $f) {
            if (! empty($have[$f->id])) {
                $rules["cf.{$f->id}"] = ['nullable', 'file', 'max:'.app(PlatformSettings::class)->uploadLimitKb(), 'mimes:pdf,jpg,jpeg,png,doc,docx'];
            }
        }

        return $rules;
    }

    /** Persist submitted values for the school's active fields; unknown field ids in the request are ignored. */
    public function save(School $school, Student|StaffProfile $profile, Collection $fields, Request $request): void
    {
        $isStudent = $profile instanceof Student;
        foreach ($fields as $f) {
            if (! $request->has("cf.{$f->id}") && ! $request->hasFile("cf.{$f->id}") && $f->type !== 'checkbox') {
                continue; // field not submitted (e.g. a partial form): leave stored value untouched
            }
            $existing = $this->valueQuery($profile)->where('custom_field_id', $f->id)->first();
            $raw = $request->input("cf.{$f->id}");
            $row = [
                'value_text' => null, 'value_number' => null, 'value_date' => null, 'value_json' => null,
            ];
            switch ($f->type) {
                case 'number': $row['value_number'] = ($raw === null || $raw === '') ? null : $raw;
                    break;
                case 'date': $row['value_date'] = ($raw === null || $raw === '') ? null : $raw;
                    break;
                case 'multiselect': $row['value_json'] = array_values((array) $raw) ?: null;
                    break;
                case 'checkbox': $row['value_text'] = $request->boolean("cf.{$f->id}") ? '1' : '0';
                    break;
                case 'file':
                    $file = $request->file("cf.{$f->id}");
                    if (! $file) {
                        continue 2;
                    }
                    if ($existing?->value_text) {
                        Storage::disk('local')->delete($existing->value_text);
                    }
                    $row['value_text'] = $file->storeAs("schools/{$school->id}/custom/".($isStudent ? 'students' : 'staff')."/{$profile->id}", bin2hex(random_bytes(10)).'.'.$file->extension(), 'local');
                    $row['file_name'] = $file->getClientOriginalName();
                    break;
                default: $row['value_text'] = ($raw === null || $raw === '') ? null : (string) $raw;
            }
            $empty = collect($row)->except('file_name')->filter(fn ($v) => $v !== null)->isEmpty();
            if ($existing) {
                $empty && $f->type !== 'file' ? $existing->delete() : $existing->forceFill($row)->save();
            } elseif (! $empty) {
                (new CustomFieldValue)->forceFill($row + [
                    'school_id' => $school->id, 'custom_field_id' => $f->id,
                    $isStudent ? 'student_id' : 'staff_profile_id' => $profile->id,
                ])->save();
            }
        }
    }

    /**
     * Values for display: every field the profile has a stored value for, plus all active fields,
     * grouped by section. Inactive fields keep showing their saved values (flagged inactive).
     */
    public function display(School $school, Student|StaffProfile $profile): Collection
    {
        $type = $profile instanceof Student ? 'student' : 'staff';
        $values = $this->valueQuery($profile)->get()->keyBy('custom_field_id');
        $fields = $school->customFields()->where('profile_type', $type)->with(['options', 'section'])
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $values->keys()))->orderBy('sort_order')->orderBy('id')->get();

        return $fields->groupBy(fn ($f) => $f->section->title)->map(fn ($group) => $group->map(fn ($f) => ['field' => $f, 'value' => $values->get($f->id), 'text' => $this->format($f, $values->get($f->id))]));
    }

    public function format(CustomField $f, ?CustomFieldValue $v): ?string
    {
        if (! $v) {
            return null;
        }

        return match ($f->type) {
            'number' => rtrim(rtrim((string) $v->value_number, '0'), '.'),
            'date' => $v->value_date?->format('d M Y'),
            'multiselect' => implode(', ', $v->value_json ?? []),
            'checkbox' => $v->value_text === '1' ? 'Yes' : 'No',
            'file' => $v->file_name,
            default => $v->value_text,
        };
    }

    public function valuesFor(Student|StaffProfile $profile): Collection
    {
        return $this->valueQuery($profile)->get()->keyBy('custom_field_id');
    }

    private function valueQuery(Student|StaffProfile $profile)
    {
        return CustomFieldValue::withoutGlobalScopes()->where('school_id', $profile->school_id)
            ->where($profile instanceof Student ? 'student_id' : 'staff_profile_id', $profile->id);
    }
}
