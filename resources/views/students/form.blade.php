@extends('layouts.app')
@php $editing = $student->exists; @endphp
@section('title', $editing ? 'Edit student' : 'Register student')
@section('content')
@php view()->share('hideErrorSummary', false); @endphp
<x-page-header :title="$editing ? 'Edit '.$student->fullName() : 'Register a student'" :subtitle="$editing ? $student->admission_number : 'Students already admitted to the school. Admission applications are not part of this release.'"
  :crumbs="['Students' => route('students.index'), $editing ? $student->fullName() : 'Register' => null]"/>
<x-form form-id="student" :files="true" :action="$editing ? route('students.update', $student->id) : route('students.store')" :method="$editing ? 'PUT' : 'POST'">
  <div class="card"><div class="card-body">
    <div class="form-section"><h3>Identity</h3>
      <div class="form-grid">
        <x-field name="first_name" label="First name" :value="$student->first_name" required autocomplete="off"/>
        <x-field name="last_name" label="Last name" :value="$student->last_name" required/>
        <x-field name="middle_name" label="Middle name" :value="$student->middle_name"/>
        <x-field name="admission_number" label="Admission number" :value="$student->admission_number" :required="$editing" :help="$editing ? null : 'Leave blank to generate the next number automatically.'"/>
        <x-field name="gender" label="Gender" type="select" blank="Select…" :options="\App\Services\StudentRegistrar::GENDERS" :value="$student->gender"/>
        <x-field name="date_of_birth" label="Date of birth" type="date" :value="$student->date_of_birth?->toDateString()" max="{{ now()->subDay()->toDateString() }}"/>
        <x-field name="admitted_on" label="Date admitted" type="date" :value="$student->admitted_on?->toDateString() ?? now()->toDateString()" max="{{ now()->toDateString() }}"/>
      </div></div>
    <div class="form-section"><h3>Contact &amp; background</h3>
      <div class="form-grid">
        <x-field name="phone" label="Phone" :value="$student->phone" inputmode="tel"/><x-field name="email" label="Email" type="email" :value="$student->email"/>
        <x-field name="address" label="Home address" :value="$student->address" full/>
        <x-field name="state_of_origin" label="State of origin" :value="$student->state_of_origin"/><x-field name="religion" label="Religion" :value="$student->religion"/>
        @can('students.update')<x-field name="medical_notes" label="Medical notes" type="textarea" :value="$student->medical_notes" full help="Sensitive. Visible only to staff who can edit students."/>@endcan
      </div></div>

    @unless($editing)
    <div class="form-section"><h3>Class placement</h3>
      @if($classes->isEmpty() || ! $currentSession)
        <x-alert type="warn">Set up a current academic session and at least one class under <a href="{{ route('academics.index') }}">Academic structure</a> to place students in a class. You can also place them later.</x-alert>
      @endif
      <div class="form-grid">
        <x-field name="academic_session_id" label="Session" type="select" blank="Current session" :options="$sessions->pluck('name', 'id')"/>
        <div></div>
        <x-field name="class_id" label="Class" type="select" blank="Not placed yet" :options="$classes->pluck('name', 'id')" fid="st-class"/>
        <div class="field"><label for="st-arm">Arm</label>
          <select class="input" id="st-arm" name="class_arm_id" data-arm-for="#st-class"><option value="">No arm</option>
            @foreach($classes as $c)@foreach($c->arms as $a)<option value="{{ $a->id }}" data-class="{{ $c->id }}" @selected(old('_form') === 'student' && old('class_arm_id') == $a->id)>{{ $c->name }} — {{ $a->name }}</option>@endforeach @endforeach</select></div>
      </div></div>
    @can('guardians.manage')
    <div class="form-section"><h3>First guardian <span class="muted small" style="font-weight:400">(optional — more can be added on the profile)</span></h3>
      <div class="form-grid">
        <x-field name="g_first_name" label="First name"/><x-field name="g_last_name" label="Last name"/>
        <x-field name="g_phone" label="Phone" inputmode="tel"/>
        <x-field name="g_relationship" label="Relationship" type="select" blank="Select…" :options="array_combine($relationships, $relationships)"/>
      </div></div>
    @endcan
    @endunless

    @include('partials.custom-inputs', ['sections' => $sections, 'values' => $values, 'filesRoute' => 'students.files', 'profileId' => $student->id])

    <div class="form-actions"><a class="btn btn-secondary" href="{{ $editing ? route('students.show', $student->id) : route('students.index') }}">Cancel</a><button class="btn" type="submit">{{ $editing ? 'Save changes' : 'Register student' }}</button></div>
  </div></div>
</x-form>
@endsection
