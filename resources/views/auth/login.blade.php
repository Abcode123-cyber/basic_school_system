@extends('layouts.guest')
@section('title', 'Sign in')
@section('content')
<h1 class="mb-2" style="font-size:1.3rem">Sign in</h1>
<form method="POST" action="{{ route('login.store') }}" novalidate>
  @csrf
  <x-field name="email" label="Email address" type="email" required autocomplete="username" autofocus/>
  <x-field name="password" label="Password" type="password" required autocomplete="current-password"/>
  <label class="check"><input type="checkbox" name="remember" value="1"> Keep me signed in on this device</label>
  <button type="submit" class="btn" style="width:100%">Sign in</button>
</form>
<p class="small mt-2" style="text-align:center"><a href="{{ route('password.request') }}">Forgot your password?</a></p>
@endsection
