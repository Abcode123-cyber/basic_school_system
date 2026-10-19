@extends('layouts.app')
@section('title', 'Custom fields')
@section('content')
@php view()->share('hideErrorSummary', true); $typeLabel = $type === 'student' ? 'Student' : 'Staff'; @endphp
<x-page-header title="Custom fields" subtitle="Add extra information to student or staff profiles without any code changes."/>
<div class="tabs" role="navigation" aria-label="Profile type">
  <a class="tab" href="{{ route('custom-fields.index', ['type' => 'student']) }}" @if($type === 'student') aria-selected="true" @endif>Student profiles</a>
  <a class="tab" href="{{ route('custom-fields.index', ['type' => 'staff']) }}" @if($type === 'staff') aria-selected="true" @endif>Staff profiles</a>
</div>
<x-alert type="info">Core details such as name, class, session and admission number are built in and cannot be replaced by custom fields. Deactivating a field hides it from forms but <strong>keeps</strong> everything already saved.</x-alert>

@foreach($sections as $section)
  <div class="card">
    <div class="card-head"><div class="row"><h2>{{ $section->title }}</h2>@unless($section->is_active)<x-badge status="inactive">Inactive section</x-badge>@endunless</div>
      <div class="row">
        <x-modal-form :form-id="'section-'.$section->id" title="Edit section" :action="route('custom-fields.sections.update', $section->id)" method="PUT">
          <x-field name="title" label="Section title" :value="$section->title" required/><x-field name="sort_order" label="Order" type="number" :value="$section->sort_order" required/>
          <input type="hidden" name="is_active" value="0"><label class="check"><input type="checkbox" name="is_active" value="1" @checked($section->is_active)> Show this section on forms and profiles</label>
        </x-modal-form>
        <x-modal-form :form-id="'field-add-'.$section->id" title="Add a field to {{ $section->title }}" :action="route('custom-fields.fields.store')" trigger="Add field" icon="plus" btn="btn btn-secondary" submit="Add field">
          <input type="hidden" name="custom_section_id" value="{{ $section->id }}">
          <x-field name="label" label="Field label" required placeholder="e.g. Blood group"/>
          <x-field name="type" label="Type" type="select" :options="$types" value="text" fid="nf-type-{{ $section->id }}" required/>
          <div data-show-when="#nf-type-{{ $section->id }}=select|multiselect"><x-field name="options" label="Options (one per line)" type="textarea" help="Needed for dropdown and multi-select fields."/></div>
          <x-field name="help_text" label="Help text" help="Optional hint shown under the field."/>
          <label class="check"><input type="checkbox" name="is_required" value="1"> Required</label>
        </x-modal-form>
      </div></div>
    <div class="table-wrap"><table class="table"><thead><tr><th>Field</th><th>Type</th><th>Required</th><th>Saved values</th><th>Status</th><th></th></tr></thead><tbody>
    @forelse($section->fields as $f)
      <tr @if(! $f->is_active) style="opacity:.65" @endif><td><strong>{{ $f->label }}</strong><div class="small muted">{{ $f->help_text }}@if($f->hasOptions()) Options: {{ $f->options->pluck('value')->implode(', ') }}@endif</div></td>
        <td>{{ $types[$f->type] }}</td><td>{{ $f->is_required ? 'Yes' : 'No' }}</td><td>{{ $valueCounts[$f->id] ?? 0 }}</td><td><x-badge :status="$f->is_active ? 'active' : 'inactive'"/></td>
        <td><div class="actions"><x-modal-form :form-id="'field-'.$f->id" title="Edit field" :action="route('custom-fields.fields.update', $f->id)" method="PUT">
          <x-field name="label" label="Field label" :value="$f->label" required/>
          <x-field name="custom_section_id" label="Section" type="select" :options="$sections->pluck('title', 'id')" :value="$f->custom_section_id"/>
          <p class="small muted">Type: <strong>{{ $types[$f->type] }}</strong> (cannot be changed because values may already exist).</p>
          @if($f->hasOptions())<x-field name="options" label="Options (one per line)" type="textarea" :value="$f->options->pluck('value')->implode(\"\n\")" help="Removing an option does not erase values people already saved."/>@endif
          <x-field name="help_text" label="Help text" :value="$f->help_text"/><x-field name="sort_order" label="Order" type="number" :value="$f->sort_order" required/>
          <input type="hidden" name="is_required" value="0"><label class="check"><input type="checkbox" name="is_required" value="1" @checked($f->is_required)> Required</label>
          <input type="hidden" name="is_active" value="0"><label class="check"><input type="checkbox" name="is_active" value="1" @checked($f->is_active)> Active (uncheck to hide; saved values are kept)</label>
        </x-modal-form></div></td></tr>
    @empty<tr><td colspan="6" class="muted">No fields in this section yet.</td></tr>@endforelse
    </tbody></table></div>
  </div>
@endforeach

@if($sections->isEmpty())<div class="card"><x-empty icon="layers" title="No custom sections yet" text="Create a section (for example “Medical information”), then add fields to it."/></div>@endif
<div class="card"><div class="card-head"><h2>New section</h2></div>
  <x-form form-id="section-add" :action="route('custom-fields.sections.store')" class="add-form" style="border-top:0">
    <input type="hidden" name="profile_type" value="{{ $type }}">
    <x-field name="title" label="Section title for {{ strtolower($typeLabel) }} profiles" placeholder="e.g. Medical information" required/>
    <button class="btn"><x-icon name="plus" size="sm"/>Add section</button>
    @if(old('_form') === 'section-add' && $errors->any())<div style="flex-basis:100%"><x-alert type="bad" style="margin:0"><ul>@foreach($errors->all() as $m)<li>{{ $m }}</li>@endforeach</ul></x-alert></div>@endif
  </x-form></div>
@endsection
