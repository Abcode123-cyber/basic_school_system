@extends('layouts.platform')
@section('title', 'Edit '.$school->name)
@section('content')
<x-page-header :title="'Edit '.$school->name" subtitle="Platform-level changes are recorded in the audit log with before and after values." :crumbs="['School directory' => route('platform.schools.index'), $school->name => route('platform.schools.show', $school->id), 'Edit' => null]"/>
<x-form form-id="school-edit" :action="route('platform.schools.update', $school->id)" method="PUT">
  <div class="card"><div class="card-body">
    <div class="form-section"><h3>Identity</h3><div class="form-grid">
      <x-field name="name" label="School name" :value="$school->name" required full/>
      <x-field name="short_name" label="Short name" :value="$school->short_name"/>
      <x-field name="school_type" label="School type" type="select" blank="Select…" :options="config('platform.school_types')" :value="$school->school_type" required/>
      <x-field name="code" label="School code" :value="$school->code" required :help="$codeEditable ? 'Can be changed only while the school is in setup.' : 'Fixed: the code cannot change once the school has left setup.'" :readonly="! $codeEditable"/>
      <x-field name="slug" label="Web address" :value="$school->slug" required help="Changing this keeps the old address working as a redirect, but bookmarks and printed links should be updated."/>
      <div class="field full"><span class="label">Education levels</span><div class="checks">@foreach(config('platform.education_levels') as $lvl)<label class="check"><input type="checkbox" name="education_levels[]" value="{{ $lvl }}" @checked(in_array($lvl, (array) (old('_form') === 'school-edit' ? old('education_levels', []) : ($school->education_levels ?? []))))> {{ $lvl }}</label>@endforeach</div></div>
    </div></div>
    <div class="form-section"><h3>Contact & address</h3><div class="form-grid">
      <x-field name="email" label="Email" type="email" :value="$school->email"/><x-field name="phone" label="Phone" :value="$school->phone"/>
      <x-field name="address" label="Address" :value="$school->address" full/><x-field name="city" label="City / town" :value="$school->city"/><x-field name="state" label="State" :value="$school->state"/>
      <x-field name="website" label="Website" type="url" :value="$school->website"/>
      <x-field name="timezone" label="Time zone" type="select" :options="array_combine(\DateTimeZone::listIdentifiers(), \DateTimeZone::listIdentifiers())" :value="$school->timezone" required/>
    </div></div>
    <div class="form-section"><h3>Branding</h3><div class="form-grid">
      <x-field name="motto" label="Motto" :value="$school->motto"/>
      <div class="field"><label for="f-school-edit-primary_color">Brand colour</label><input class="input" style="height:44px;padding:4px" type="color" id="f-school-edit-primary_color" name="primary_color" value="{{ old('_form') === 'school-edit' ? old('primary_color', $school->primary_color) : $school->primary_color }}"></div>
    </div><p class="small muted">The logo is uploaded by the school itself from its own settings.</p></div>
    <div class="form-section"><h3>Primary administrator</h3>
      <x-field name="primary_membership_id" label="Designated primary administrator" type="select" blank="— none —" :options="$admins->mapWithKeys(fn ($m) => [$m->id => $m->user->name.' ('.$m->user->email.')'])" :value="$school->primary_membership_id" help="Must be an active administrator of this school. To invite someone new, use the Access tab on the school page."/>
    </div>
    <div class="form-actions"><a class="btn btn-secondary" href="{{ route('platform.schools.show', $school->id) }}">Cancel</a><button class="btn">Save changes</button></div>
  </div></div>
</x-form>
@endsection
