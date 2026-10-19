@extends('layouts.app')
@php $editing = $staff->exists; @endphp
@section('title', $editing ? 'Edit staff' : 'Add staff')
@section('content')
<x-page-header :title="$editing ? 'Edit '.$staff->fullName() : 'Add a staff member'" :subtitle="$editing ? $staff->staff_number : null" :crumbs="['Staff' => route('staff.index'), $editing ? $staff->fullName() : 'Add' => null]"/>
<x-form form-id="staff" :files="true" :action="$editing ? route('staff.update', $staff->id) : route('staff.store')" :method="$editing ? 'PUT' : 'POST'">
  <div class="card"><div class="card-body">
    <div class="form-section"><h3>Personal details</h3><div class="form-grid">
      <x-field name="title" label="Title" :value="$staff->title" placeholder="Mr, Mrs, Dr…"/>
      <x-field name="staff_number" label="Staff number" :value="$staff->staff_number" :required="$editing" :help="$editing ? null : 'Leave blank to generate automatically.'"/>
      <x-field name="first_name" label="First name" :value="$staff->first_name" required/><x-field name="last_name" label="Last name" :value="$staff->last_name" required/>
      <x-field name="middle_name" label="Middle name" :value="$staff->middle_name"/>
      <x-field name="gender" label="Gender" type="select" blank="Select…" :options="['Male' => 'Male', 'Female' => 'Female']" :value="$staff->gender"/>
      <x-field name="date_of_birth" label="Date of birth" type="date" :value="$staff->date_of_birth?->toDateString()"/>
      <x-field name="marital_status" label="Marital status" type="select" blank="Select…" :options="array_combine(['Single','Married','Divorced','Widowed'], ['Single','Married','Divorced','Widowed'])" :value="$staff->marital_status"/>
      <x-field name="state_of_origin" label="State of origin" :value="$staff->state_of_origin"/>
    </div></div>
    <div class="form-section"><h3>Contact</h3><div class="form-grid">
      <x-field name="phone" label="Phone" :value="$staff->phone" inputmode="tel"/><x-field name="email" label="Email" type="email" :value="$staff->email"/>
      <x-field name="address" label="Address" :value="$staff->address" full/>
      <x-field name="next_of_kin_name" label="Next of kin" :value="$staff->next_of_kin_name"/><x-field name="next_of_kin_phone" label="Next of kin phone" :value="$staff->next_of_kin_phone" inputmode="tel"/>
    </div></div>

    @unless($editing)
    <div class="form-section"><h3>Employment</h3><div class="form-grid">
      <x-field name="job_title" label="Job title" required placeholder="e.g. Mathematics Teacher"/>
      <x-field name="starts_on" label="Start date" type="date" :value="now()->toDateString()" required max="{{ now()->toDateString() }}"/>
      <x-field name="department_id" label="Department" type="select" blank="None" :options="$departments->pluck('name', 'id')"/>
      <x-field name="staff_category_id" label="Category" type="select" blank="None" :options="$categories->pluck('name', 'id')"/>
      <x-field name="employment_type" label="Employment type" type="select" :options="\App\Models\StaffEmployment::TYPES" value="full_time" required/>
    </div></div>
    @endunless

    @if($editing && $members)
    <div class="form-section"><h3>Sign-in account</h3>
      <x-field name="membership_id" label="Linked login" type="select" blank="No login linked" :options="$members" :value="$staff->membership_id" help="A staff record does not need a login. Employment status is separate from whether this person can sign in."/>
    </div>
    @endif

    @include('partials.custom-inputs', ['sections' => $sections, 'values' => $values, 'filesRoute' => 'staff.files', 'profileId' => $staff->id])
    <div class="form-actions"><a class="btn btn-secondary" href="{{ $editing ? route('staff.show', $staff->id) : route('staff.index') }}">Cancel</a><button class="btn">{{ $editing ? 'Save changes' : 'Add staff member' }}</button></div>
  </div></div>
</x-form>
@endsection
