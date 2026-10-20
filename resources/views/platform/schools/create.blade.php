@extends('layouts.platform')
@section('title', 'Add school')
@section('content')
<x-page-header title="Add a school" subtitle="Creates the workspace, default roles and settings, and emails the first administrator a secure setup link — no password is ever shown or sent." :crumbs="['School directory' => route('platform.schools.index'), 'Add school' => null]"/>
<x-form form-id="school-create" :action="route('platform.schools.store')" class="">
  <input type="hidden" name="submission_id" value="{{ old('submission_id', $submissionId) }}">
  <div class="card"><div class="card-body">
    <div class="form-section"><h3>School identity</h3><div class="form-grid">
      <x-field name="name" label="School name" required full/>
      <x-field name="short_name" label="Short name" help="Shown in the school's top bar."/>
      <x-field name="school_type" label="School type" type="select" blank="Select…" :options="config('platform.school_types')" required/>
      <x-field name="slug" label="Web address" help="Letters, numbers, dashes: /schools/your-address. Leave blank to generate from the name."/>
      <x-field name="code" label="School code" help="Leave blank to generate. Fixed once the school leaves setup."/>
      <div class="field full"><span class="label">Education levels</span><div class="checks">@foreach(config('platform.education_levels') as $lvl)<label class="check"><input type="checkbox" name="education_levels[]" value="{{ $lvl }}" @checked(in_array($lvl, (array) old('education_levels', [])))> {{ $lvl }}</label>@endforeach</div></div>
    </div></div>
    <div class="form-section"><h3>Contact</h3><div class="form-grid">
      <x-field name="email" label="School email" type="email"/><x-field name="phone" label="School phone" inputmode="tel"/>
      <x-field name="city" label="City / town"/><x-field name="state" label="State"/>
    </div></div>
    <div class="form-section"><h3>First administrator</h3><div class="form-grid">
      <x-field name="admin_name" label="Full name" required/>
      <x-field name="admin_email" label="Email address" type="email" required help="They receive a single-use link to choose their own password. An existing account keeps its password."/>
    </div></div>
    <div class="form-section"><label class="check"><input type="checkbox" name="activate_now" value="1" @checked(old('_form') === 'school-create' ? old('activate_now') : true)> <span>Activate the school immediately<br><span class="small muted">Untick to leave it in “setup pending” — nobody at the school can sign in until you activate it.</span></span></label></div>
    <div class="form-actions"><a class="btn btn-secondary" href="{{ route('platform.schools.index') }}">Cancel</a><button class="btn" type="submit">Create school</button></div>
  </div></div>
</x-form>
@endsection
