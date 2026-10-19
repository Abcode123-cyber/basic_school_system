<?php

namespace App\Http\Controllers;

use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Services\CustomFieldService;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CustomFieldController extends Controller
{
    private const MAX_FIELDS = 60;

    public function index(Request $request)
    {
        $school = $this->school();
        $type = $request->input('type') === 'staff' ? 'staff' : 'student';
        $sections = $school->customSections()->where('profile_type', $type)->with(['fields.options'])->orderBy('sort_order')->orderBy('id')->get();
        $valueCounts = CustomFieldValue::where('school_id', $school->id)->selectRaw('custom_field_id, count(*) as n')->groupBy('custom_field_id')->pluck('n', 'custom_field_id');

        return view('custom-fields.index', ['type' => $type, 'sections' => $sections, 'valueCounts' => $valueCounts, 'types' => CustomFieldService::TYPES]);
    }

    public function storeSection(Request $request)
    {
        $school = $this->school();
        $data = $request->validate([
            'profile_type' => ['required', Rule::in(['student', 'staff'])],
            'title' => ['required', 'string', 'max:100', Rule::unique('custom_sections')->where('school_id', $school->id)->where('profile_type', $request->input('profile_type'))],
        ]);
        $section = $school->customSections()->create($data + ['sort_order' => ($school->customSections()->where('profile_type', $data['profile_type'])->max('sort_order') ?? 0) + 1]);
        Audit::log('custom_fields.section_created', $section, "Section “{$section->title}” created for {$data['profile_type']} profiles");

        return redirect()->route('custom-fields.index', ['type' => $data['profile_type']])->with('status', "Section “{$section->title}” created. Add fields to it next.");
    }

    public function updateSection(Request $request, int $id)
    {
        $school = $this->school();
        $section = $school->customSections()->findOrFail($id);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:100', Rule::unique('custom_sections')->where('school_id', $school->id)->where('profile_type', $section->profile_type)->ignore($section->id)],
            'sort_order' => ['required', 'integer', 'between:0,999'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $section->update(['title' => $data['title'], 'sort_order' => $data['sort_order'], 'is_active' => $request->boolean('is_active')]);
        Audit::log('custom_fields.section_updated', $section, "Section “{$section->title}” updated");

        return redirect()->route('custom-fields.index', ['type' => $section->profile_type])->with('status', 'Section updated.');
    }

    public function storeField(Request $request)
    {
        $school = $this->school();
        $data = $request->validate([
            'custom_section_id' => ['required', Rule::exists('custom_sections', 'id')->where('school_id', $school->id)],
            'label' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(array_keys(CustomFieldService::TYPES))],
            'is_required' => ['nullable', 'boolean'],
            'help_text' => ['nullable', 'string', 'max:190'],
            'options' => ['nullable', 'string', 'max:3000'],
        ]);
        $section = $school->customSections()->findOrFail($data['custom_section_id']);
        if ($school->customFields()->where('profile_type', $section->profile_type)->count() >= self::MAX_FIELDS) {
            throw ValidationException::withMessages(['label' => 'You have reached the limit of '.self::MAX_FIELDS.' custom fields for this profile type.']);
        }
        $options = $this->parseOptions($data['options'] ?? '');
        if (in_array($data['type'], ['select', 'multiselect'], true) && count($options) < 1) {
            throw ValidationException::withMessages(['options' => 'Enter at least one option, one per line.']);
        }

        $field = DB::transaction(function () use ($school, $data, $section, $options, $request) {
            $field = $school->customFields()->create([
                'custom_section_id' => $section->id, 'profile_type' => $section->profile_type, 'key' => $this->uniqueKey($data['label'], $section->profile_type),
                'label' => $data['label'], 'type' => $data['type'], 'is_required' => $request->boolean('is_required'), 'help_text' => $data['help_text'] ?? null,
                'sort_order' => ($section->fields()->max('sort_order') ?? 0) + 1,
            ]);
            $this->syncOptions($field, $options);

            return $field;
        });
        Audit::log('custom_fields.field_created', $field, "Field “{$field->label}” created", ['type' => $field->type, 'profile' => $field->profile_type]);

        return redirect()->route('custom-fields.index', ['type' => $section->profile_type])->with('status', "Field “{$field->label}” added. It now appears on {$section->profile_type} forms.");
    }

    public function updateField(Request $request, int $id)
    {
        $school = $this->school();
        $field = $school->customFields()->findOrFail($id);
        $data = $request->validate([
            'label' => ['required', 'string', 'max:120'],
            'custom_section_id' => ['required', Rule::exists('custom_sections', 'id')->where('school_id', $school->id)->where('profile_type', $field->profile_type)],
            'is_required' => ['nullable', 'boolean'], 'is_active' => ['nullable', 'boolean'],
            'help_text' => ['nullable', 'string', 'max:190'], 'sort_order' => ['required', 'integer', 'between:0,999'],
            'options' => ['nullable', 'string', 'max:3000'],
        ]);
        $options = $this->parseOptions($data['options'] ?? '');
        if ($field->hasOptions() && count($options) < 1) {
            throw ValidationException::withMessages(['options' => 'A dropdown needs at least one option.']);
        }
        DB::transaction(function () use ($field, $data, $options, $request) {
            $field->update([
                'label' => $data['label'], 'custom_section_id' => $data['custom_section_id'], 'is_required' => $request->boolean('is_required'),
                'is_active' => $request->boolean('is_active'), 'help_text' => $data['help_text'] ?? null, 'sort_order' => $data['sort_order'],
            ]);
            if ($field->hasOptions()) {
                $this->syncOptions($field, $options);
            }
        });
        Audit::log('custom_fields.field_updated', $field, "Field “{$field->label}” ".($field->is_active ? 'updated' : 'deactivated (saved values kept)'));

        return redirect()->route('custom-fields.index', ['type' => $field->profile_type])->with('status', $field->is_active ? 'Field updated.' : 'Field deactivated. Existing values are kept and still visible on profiles.');
    }

    private function parseOptions(string $raw): array
    {
        return collect(preg_split('/\R/', $raw))->map(fn ($o) => trim($o))->filter()->unique()->map(fn ($o) => Str::limit($o, 100, ''))->values()->take(50)->all();
    }

    private function syncOptions(CustomField $field, array $options): void
    {
        $field->options()->whereNotIn('value', $options)->delete();
        foreach ($options as $i => $value) {
            $field->options()->updateOrCreate(['value' => $value], ['sort_order' => $i]);
        }
    }

    private function uniqueKey(string $label, string $type): string
    {
        $base = Str::slug($label, '_') ?: 'field';
        $key = $base;
        $i = 2;
        while ($this->school()->customFields()->where('profile_type', $type)->where('key', $key)->exists()) {
            $key = $base.'_'.$i++;
        }

        return $key;
    }
}
