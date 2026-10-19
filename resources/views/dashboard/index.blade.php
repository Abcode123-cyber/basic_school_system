@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
<x-page-header :title="'Welcome, '.explode(' ', auth()->user()->name)[0]" :subtitle="$session ? $session->name.($term ? ' · '.$term->name : '') : 'No current academic session is set yet.'">
  @can('students.create')<a class="btn" href="{{ route('students.create') }}"><x-icon name="user-plus"/>Register student</a>@endcan
  @can('students.import')<a class="btn btn-secondary" href="{{ route('imports.create') }}"><x-icon name="upload"/>Import students</a>@endcan
</x-page-header>

@php $setupPending = collect($setup)->filter(fn ($s) => ! $s[1] && auth()->user()->can($s[3])); @endphp
@if($setupPending->isNotEmpty())
<div class="card mb-2"><div class="card-head"><h2>Get started</h2><span class="muted small">{{ 4 - $setupPending->count() }} of 4 steps complete</span></div>
  <ul class="list-plain" style="padding:0 20px">
    @foreach($setup as [$label, $done, $url, $perm])
      @if(auth()->user()->can($perm) || $done)
      <li class="row between"><span class="row">@if($done)<x-icon name="check-circle" style="color:var(--ok)"/>@else<x-icon name="clock" style="color:var(--muted)"/>@endif <span @class(['muted' => $done])>{{ $label }}</span></span>
        @unless($done)<a class="btn btn-secondary btn-sm" href="{{ $url }}">Start<x-icon name="chevron-right" size="sm"/></a>@else<x-badge type="ok">Done</x-badge>@endunless</li>
      @endif
    @endforeach
  </ul></div>
@endif

<div class="grid grid-4 mb-2">
  @isset($studentCount)<a class="card stat" href="{{ route('students.index') }}" style="color:inherit;text-decoration:none"><span class="stat-icon"><x-icon name="cap"/></span><span><span class="stat-value">{{ number_format($studentCount) }}</span><br><span class="stat-label">Active students</span></span></a>@endisset
  @isset($guardianCount)<a class="card stat" href="{{ route('guardians.index') }}" style="color:inherit;text-decoration:none"><span class="stat-icon"><x-icon name="users"/></span><span><span class="stat-value">{{ number_format($guardianCount) }}</span><br><span class="stat-label">Guardians</span></span></a>@endisset
  @isset($staffCount)<a class="card stat" href="{{ route('staff.index') }}" style="color:inherit;text-decoration:none"><span class="stat-icon"><x-icon name="briefcase"/></span><span><span class="stat-value">{{ number_format($staffCount) }}</span><br><span class="stat-label">Active staff</span></span></a>@endisset
  @isset($withoutGuardian)<a class="card stat" href="{{ route('students.index', ['no_guardian' => 1]) }}" style="color:inherit;text-decoration:none"><span class="stat-icon" style="background:var(--warn-bg);color:var(--warn)"><x-icon name="alert"/></span><span><span class="stat-value">{{ number_format($withoutGuardian) }}</span><br><span class="stat-label">Students without a guardian</span></span></a>@endisset
</div>

<div class="grid grid-main">
  @isset($byClass)
  <div class="card"><div class="card-head"><h2>Students by class</h2></div>
    @if($byClass->isEmpty())
      <x-empty icon="cap" title="No enrolled students yet" text="Students appear here once they are placed in a class."/>
    @else
      @php $max = max(1, $byClass->max('total')); @endphp
      <div class="card-body">
      @foreach($byClass as $row)
        <div class="row" style="margin-bottom:10px"><span style="width:120px">{{ $row->name }}</span>
          <div style="flex:1;background:var(--brand-50);border-radius:6px;height:12px" role="img" aria-label="{{ $row->name }}: {{ $row->total }} students"><div style="width:{{ round($row->total / $max * 100) }}%;background:var(--brand);height:100%;border-radius:6px"></div></div>
          <strong style="width:42px;text-align:right">{{ $row->total }}</strong></div>
      @endforeach
      </div>
    @endif
  </div>
  @endisset
  @isset($recent)
  <div class="card"><div class="card-head"><h2>Recent activity</h2><a class="small" href="{{ route('audit.index') }}">View all</a></div>
    @if($recent->isEmpty())<x-empty icon="clock" title="Nothing yet" text="Administrative actions will be listed here."/>
    @else<ul class="list-plain" style="padding:0 20px">@foreach($recent as $log)<li><div>{{ $log->summary ?? $log->action }}</div><div class="small muted">{{ $log->actor?->name ?? 'System' }} · {{ $log->created_at->diffForHumans() }}</div></li>@endforeach</ul>@endif
  </div>
  @endisset
</div>
@endsection
