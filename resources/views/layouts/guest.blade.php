@extends('layouts.base')
@section('body')
<main class="hero-auth" id="main">
  <div class="auth-card">
    <div class="brand">
      <span class="brand-mark" aria-hidden="true"><x-icon name="cap" size="lg"/></span>
      <div><div class="brand-name">{{ $platformName ?? config('app.name') }}</div><div class="brand-sub">School management for Nigerian schools</div></div>
    </div>
    @if(! empty($maintenanceNotice))<x-alert type="info" title="Notice:">{{ $maintenanceNotice }}</x-alert>@endif
    @include('partials.flash')
    @yield('content')
  </div>
</main>
@endsection
