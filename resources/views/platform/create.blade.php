@extends('layouts.platform')
@section('title', 'Add school')
@section('content')
<x-page-header title="Add a school" subtitle="Creates the workspace, default roles and its first administrator." :crumbs="['Schools' => route('platform.schools.index'), 'Add' => null]"/>
<form method="POST" action="{{ route('platform.schools.store') }}" class="card" novalidate>
  @csrf
  <div class="card-body">
    <div class="form-section"><h3>School</h3>
      <div class="form-grid">
        <x-field name="name" label="School name" required full/>
        <x-field name="short_name" label="Short name" help="Shown in the top bar. Optional."/>
        <x-field name="slug" label="Web address" help="Letters, numbers and dashes. Leave blank to generate from the name."/>
        <x-field name="city" label="City / town"/><x-field name="state" label="State"/>
      </div></div>
    <div class="form-section"><h3>First administrator</h3>
      <div class="form-grid">
        <x-field name="admin_name" label="Full name" required/>
        <x-field name="admin_email" label="Email address" type="email" required help="If this person already has an account they keep their current password."/>
        <x-field name="admin_password" label="Temporary password" type="password" help="Required for a new account: 10+ characters with letters and numbers. Ask them to change it."/>
      </div></div>
    <div class="form-actions"><a class="btn btn-secondary" href="{{ route('platform.schools.index') }}">Cancel</a><button class="btn" type="submit">Create school</button></div>
  </div>
</form>
@endsection
