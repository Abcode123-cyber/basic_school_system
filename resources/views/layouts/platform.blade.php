@extends('layouts.base')
@section('body')
<header class="topbar">
  <strong>{{ config('app.name') }} · Platform</strong>
  <details class="user-menu"><summary aria-label="Account menu"><x-avatar :initials="strtoupper(substr(auth()->user()->name,0,1))"/></summary>
    <div class="panel"><div class="small muted" style="padding:6px 10px">{{ auth()->user()->email }}</div>
    <a href="{{ route('home') }}"><x-icon name="swap"/>My schools</a>
    <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" data-no-loading><x-icon name="logout"/>Sign out</button></form></div></details>
</header>
<main class="content" id="main">@include('partials.flash')@yield('content')</main>
@endsection
