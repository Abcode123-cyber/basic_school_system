@extends('layouts.guest')
@section('title', 'Choose a new password')
@section('content')
<h1 class="mb-2" style="font-size:1.3rem">Choose a new password</h1>
<form method="POST" action="{{ route('password.update') }}" novalidate>
  @csrf
  <input type="hidden" name="token" value="{{ $token }}">
  <x-field name="email" label="Email address" type="email" :value="$email" required/>
  <x-field name="password" label="New password" type="password" required help="At least 10 characters, with letters and numbers." autocomplete="new-password"/>
  <x-field name="password_confirmation" label="Confirm new password" type="password" required autocomplete="new-password"/>
  <button type="submit" class="btn" style="width:100%">Reset password</button>
</form>
@endsection
