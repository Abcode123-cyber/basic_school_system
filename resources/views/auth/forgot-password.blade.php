@extends('layouts.guest')
@section('title', 'Reset password')
@section('content')
<h1 class="mb-1" style="font-size:1.3rem">Forgot your password?</h1>
<p class="muted small">Enter your email address and we'll send you a link to choose a new one.</p>
<form method="POST" action="{{ route('password.email') }}" novalidate>
  @csrf
  <x-field name="email" label="Email address" type="email" required autofocus/>
  <button type="submit" class="btn" style="width:100%">Email reset link</button>
</form>
<p class="small mt-2" style="text-align:center"><a href="{{ route('login') }}">Back to sign in</a></p>
@endsection
