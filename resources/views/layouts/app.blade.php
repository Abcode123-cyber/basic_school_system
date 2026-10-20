@extends('layouts.base')
@php
  $nav = [
    'Overview' => [['Dashboard', 'dashboard', 'home', null, 'dashboard']],
    'People' => [
      ['Students', 'students.index', 'cap', 'students.view', 'students.*'],
      ['Guardians', 'guardians.index', 'users', 'guardians.view', 'guardians.*'],
      ['Staff', 'staff.index', 'briefcase', 'staff.view', 'staff.*'],
    ],
    'Academics' => [
      ['Academic structure', 'academics.index', 'book', 'academics.view', 'academics.*'],
      ['Custom fields', 'custom-fields.index', 'layers', 'custom_fields.manage', 'custom-fields.*'],
    ],
    'Data' => [
      ['Imports', 'imports.index', 'upload', 'students.import', 'imports.*'],
      ['Reports', 'reports.index', 'chart', 'reports.view', 'reports.*'],
    ],
    'Administration' => [
      ['Users & roles', 'access.index', 'shield', 'access.manage', 'access.*'],
      ['School settings', 'settings.edit', 'sliders', 'school.settings', 'settings.*'],
      ['Audit log', 'audit.index', 'clock', 'audit.view', 'audit.*'],
    ],
    'Support' => [['Help & support', 'help.index', 'info', null, 'help.*']],
  ];
@endphp
@section('body')
<a class="skip-link" href="#main">Skip to content</a>
<div class="app">
  <aside class="sidebar" id="sidebar" aria-label="Primary">
    <a class="brand" href="{{ route('dashboard') }}">
      <span class="brand-mark">@if($school->logo_path)<img src="{{ route('settings.logo') }}" alt="">@else{{ $school->initials() }}@endif</span>
      <span><span class="brand-name">{{ $school->name }}</span><br><span class="brand-sub">School workspace</span></span>
    </a>
    <nav>
      @foreach($nav as $group => $items)
        @php $visible = collect($items)->filter(fn ($i) => \Illuminate\Support\Facades\Route::has($i[1]) && ($i[3] === null || auth()->user()->can($i[3]))); @endphp
        @if($visible->isNotEmpty())
          <div class="nav-group">
            <div class="nav-label">{{ $group }}</div>
            @foreach($visible as [$label, $route, $icon, $perm, $pattern])
              <a class="nav-link" href="{{ route($route) }}" @if(request()->routeIs($pattern)) aria-current="page" @endif><x-icon :name="$icon"/>{{ $label }}</a>
            @endforeach
          </div>
        @endif
      @endforeach
    </nav>
    <div class="sidebar-foot">{{ $platformName ?? config('app.name') }}</div>
  </aside>
  <div class="overlay" aria-hidden="true"></div>
  <div class="main">
    <header class="topbar">
      <button type="button" class="btn btn-secondary btn-sm menu-btn" data-nav-toggle aria-controls="sidebar" aria-label="Open navigation"><x-icon name="menu"/></button>
      <span class="school-pill">{{ $school->short_name ?: $school->name }}</span>
      @if($currentSession = $school->currentSession())<span class="badge badge-info">{{ $currentSession->name }}@if($t = $school->currentTerm()) · {{ $t->name }}@endif</span>@endif
      <details class="user-menu">
        <summary aria-label="Account menu"><x-avatar :initials="strtoupper(substr(auth()->user()->name, 0, 1))"/><span class="who small">{{ auth()->user()->name }}</span></summary>
        <div class="panel">
          <div class="small muted" style="padding:6px 10px">{{ auth()->user()->email }}</div>
          @if(auth()->user()->memberships()->where('status','active')->count() > 1 || auth()->user()->is_platform_admin)
            <a href="{{ route('home') }}"><x-icon name="swap"/>Switch school</a>
          @endif
          @if(auth()->user()->isPlatformStaff())<a href="{{ route('platform.dashboard') }}"><x-icon name="building"/>Platform console</a>@endif
          <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" data-no-loading><x-icon name="logout"/>Sign out</button></form>
        </div>
      </details>
    </header>
    <main class="content" id="main">
      @if(! empty($supportGrant))
        <x-alert type="warn" title="Read-only support session"><span>You are viewing this school as platform support, not as a school user. It ends at {{ $supportGrant->expires_at->format('H:i') }}. Purpose: {{ $supportGrant->purpose }}</span>
          <form method="POST" action="{{ route('platform.support-session.revoke', $supportGrant->id) }}" style="display:inline">@csrf @method('DELETE')<button class="btn btn-secondary btn-sm" data-no-loading>End session</button></form></x-alert>
      @endif
      @if(! empty($maintenanceNotice))<x-alert type="info" title="Notice:">{{ $maintenanceNotice }}</x-alert>@endif
      @foreach($announcements ?? [] as $ann)<x-alert :type="['info' => 'info', 'warning' => 'warn', 'critical' => 'bad'][$ann->severity]" :title="$ann->title">{{ $ann->body }}</x-alert>@endforeach
      @include('partials.flash')
      @yield('content')
    </main>
  </div>
</div>
@endsection
