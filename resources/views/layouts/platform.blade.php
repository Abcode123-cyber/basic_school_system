@extends('layouts.base')
@section('head')<style>:root { --brand: #4f46e5; --side: #17123d; --side-ink: #cfcdf0; --side-muted: #918fc4; }</style>@endsection
@php
  $u = auth()->user();
  $nav = [
    'Overview' => [['Dashboard', 'platform.dashboard', 'home', 'dashboard.view', 'platform.dashboard']],
    'Schools' => [
      ['School directory', 'platform.schools.index', 'building', 'schools.view', 'platform.schools.index|platform.schools.show|platform.schools.edit'],
      ['Add school', 'platform.schools.create', 'plus', 'schools.create', 'platform.schools.create'],
    ],
    'Operations' => [
      ['Usage & reports', 'platform.usage', 'chart', 'reports.view', 'platform.usage'],
      ['Support requests', 'platform.support.index', 'users', 'support.manage', 'platform.support.*'],
      ['Announcements', 'platform.announcements.index', 'info', 'announcements.manage', 'platform.announcements.*'],
    ],
    'Governance' => [
      ['Audit log', 'platform.audit', 'clock', 'audit.view', 'platform.audit'],
      ['Platform users', 'platform.users.index', 'shield', 'platform_users.manage', 'platform.users.*'],
      ['Settings', 'platform.settings', 'sliders', 'settings.manage', 'platform.settings'],
    ],
    'System' => [['Health & backups', 'platform.health', 'check-circle', 'health.view', 'platform.health']],
  ];
@endphp
@section('body')
<a class="skip-link" href="#main">Skip to content</a>
<div class="app">
  <aside class="sidebar" id="sidebar" aria-label="Platform navigation">
    <a class="brand" href="{{ route('platform.dashboard') }}">
      <span class="brand-mark"><x-icon name="layers" size="lg"/></span>
      <span><span class="brand-name">{{ $platformName ?? config('app.name') }}</span><br><span class="brand-sub">Platform console</span></span>
    </a>
    <nav>
      @foreach($nav as $group => $items)
        @php $visible = collect($items)->filter(fn ($i) => \Illuminate\Support\Facades\Route::has($i[1]) && $u->platformCan($i[3])); @endphp
        @if($visible->isNotEmpty())
          <div class="nav-group"><div class="nav-label">{{ $group }}</div>
          @foreach($visible as [$label, $route, $icon, $perm, $pattern])
            <a class="nav-link" href="{{ route($route) }}" @if(request()->routeIs(...explode('|', $pattern))) aria-current="page" @endif><x-icon :name="$icon"/>{{ $label }}</a>
          @endforeach</div>
        @endif
      @endforeach
    </nav>
    <div class="sidebar-foot">Signed in as {{ config('platform.roles')[$u->platform_role]['name'] ?? 'platform staff' }}</div>
  </aside>
  <div class="overlay" aria-hidden="true"></div>
  <div class="main">
    <header class="topbar">
      <button type="button" class="btn btn-secondary btn-sm menu-btn" data-nav-toggle aria-controls="sidebar" aria-label="Open navigation"><x-icon name="menu"/></button>
      <span class="school-pill">Platform administration</span>
      <details class="user-menu"><summary aria-label="Account menu"><x-avatar :initials="strtoupper(substr($u->name, 0, 1))"/><span class="who small">{{ $u->name }}</span></summary>
        <div class="panel"><div class="small muted" style="padding:6px 10px">{{ $u->email }}</div>
          @if($u->memberships()->where('status','active')->exists())<a href="{{ route('home') }}"><x-icon name="swap"/>My schools</a>@endif
          <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" data-no-loading><x-icon name="logout"/>Sign out</button></form></div></details>
    </header>
    <main class="content" id="main">
      @include('partials.flash')
      @yield('content')
    </main>
  </div>
</div>
@endsection
