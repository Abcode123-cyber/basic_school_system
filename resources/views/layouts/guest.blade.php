@extends('layouts.base')
@section('body')
<main class="hero-auth" id="main">
  <div class="auth-card">
    <div class="brand">
      <span class="brand-mark" aria-hidden="true"><x-icon name="cap" size="lg"/></span>
      <div><div class="brand-name">{{ config('app.name') }}</div><div class="brand-sub">School management for Nigerian schools</div></div>
    </div>
    @include('partials.flash')
    @yield('content')
  </div>
</main>
@endsection
