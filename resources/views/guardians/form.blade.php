@extends('layouts.app')
@php $editing = $guardian->exists; $dupes = session('duplicates'); @endphp
@section('title', $editing ? 'Edit guardian' : 'Add guardian')
@section('content')
<x-page-header :title="$editing ? 'Edit '.$guardian->fullName() : 'Add a guardian'" :crumbs="['Guardians' => route('guardians.index'), $editing ? $guardian->fullName() : 'Add' => null]"/>
@if($dupes)
  <x-alert type="warn" title="A guardian with the same phone number or email already exists in this school:">
    @foreach($dupes as $d)<div>• <a href="{{ route('guardians.show', $d['id']) }}">{{ $d['name'] }}</a> — {{ $d['phone'] ?? $d['email'] }}</div>@endforeach
    Use the existing record if it is the same person. Otherwise tick “Create anyway” below and save again.
  </x-alert>
@endif
<x-form form-id="guardian" :action="$editing ? route('guardians.update', $guardian->id) : route('guardians.store')" :method="$editing ? 'PUT' : 'POST'">
  <div class="card"><div class="card-body">
    <div class="form-grid">
      <x-field name="title" label="Title" :value="$guardian->title" placeholder="Mr, Mrs, Dr…"/><x-field name="gender" label="Gender" type="select" blank="Select…" :options="['Male' => 'Male', 'Female' => 'Female']" :value="$guardian->gender"/>
      <x-field name="first_name" label="First name" :value="$guardian->first_name" required/><x-field name="last_name" label="Last name" :value="$guardian->last_name" required/>
      <x-field name="phone" label="Phone" :value="$guardian->phone" inputmode="tel"/><x-field name="alt_phone" label="Alternative phone" :value="$guardian->alt_phone" inputmode="tel"/>
      <x-field name="email" label="Email" type="email" :value="$guardian->email"/><x-field name="occupation" label="Occupation" :value="$guardian->occupation"/>
      <x-field name="address" label="Address" :value="$guardian->address" full/>
    </div>
    @if($dupes && ! $editing)<label class="check"><input type="checkbox" name="confirm_duplicate" value="1"> Create anyway as a separate guardian</label>@endif
    <div class="form-actions"><a class="btn btn-secondary" href="{{ $editing ? route('guardians.show', $guardian->id) : route('guardians.index') }}">Cancel</a><button class="btn">{{ $editing ? 'Save changes' : 'Save guardian' }}</button></div>
  </div></div>
</x-form>
@endsection
