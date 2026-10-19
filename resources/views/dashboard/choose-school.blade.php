@extends('layouts.guest')
@section('title', 'Choose a school')
@section('content')
<h1 class="mb-1" style="font-size:1.3rem">Choose a school</h1>
<p class="muted small">You have access to more than one school workspace.</p>
@forelse($memberships as $m)
  <a class="card" href="{{ route('dashboard', $m->school->slug) }}" style="display:flex;gap:12px;align-items:center;padding:14px;margin-bottom:10px;color:inherit">
    <x-avatar :initials="$m->school->initials()"/>
    <span class="grow"><strong>{{ $m->school->name }}</strong><br><span class="small muted">{{ $m->school->city }}{{ $m->school->state ? ', '.$m->school->state : '' }}</span></span>
    <x-icon name="chevron-right"/>
  </a>
@empty
  <x-empty icon="building" title="No school access yet" text="Your account is not linked to an active school. Ask your school administrator to add you."/>
@endforelse
@if(auth()->user()->is_platform_admin)<p class="small"><a href="{{ route('platform.schools.index') }}">Open platform administration</a></p>@endif
<form method="POST" action="{{ route('logout') }}" class="mt-2">@csrf<button class="btn btn-secondary" style="width:100%" data-no-loading>Sign out</button></form>
@endsection
