@extends('layouts.platform')
@section('title', 'Platform dashboard')
@section('content')
@php $u = auth()->user(); $sc = $statusCounts; $fmt = fn ($b) => $b >= 1048576 ? round($b / 1048576, 1).' MB' : round($b / 1024).' KB'; @endphp
<x-page-header title="Platform overview" subtitle="Live figures from the database. Period: {{ $label }}"/>
<form method="GET" class="card mb-2"><div class="toolbar" style="border-radius:var(--radius)">
  <div class="field"><label for="days">Period</label><select class="input" id="days" name="days" onchange="this.form.querySelectorAll('[name=from],[name=to]').forEach(e=>e.value='');this.form.submit()">@foreach([7 => 'Last 7 days', 30 => 'Last 30 days', 90 => 'Last 90 days', 365 => 'Last 12 months'] as $d => $l)<option value="{{ $d }}" @selected((int) ($days ?: 30) === $d)>{{ $l }}</option>@endforeach</select></div>
  <div class="field"><label for="from">Or from</label><input class="input" type="date" id="from" name="from" value="{{ request('from') }}"></div>
  <div class="field"><label for="to">to</label><input class="input" type="date" id="to" name="to" value="{{ request('to') }}"></div>
  <button class="btn btn-secondary">Apply</button>
</div></form>

@foreach($warnings as [$lvl, $msg])<x-alert :type="$lvl === 'bad' ? 'bad' : ($lvl === 'info' ? 'info' : 'warn')">{{ $msg }}</x-alert>@endforeach

<div class="grid grid-4 mb-2">
  <a class="card stat" href="{{ route('platform.schools.index') }}" style="color:inherit;text-decoration:none"><span class="stat-icon"><x-icon name="building"/></span><span><span class="stat-value">{{ $schoolsTotal }}</span><br><span class="stat-label">Registered schools</span></span></a>
  <a class="card stat" href="{{ route('platform.schools.index', ['status' => 'active']) }}" style="color:inherit;text-decoration:none"><span class="stat-icon" style="background:var(--ok-bg);color:var(--ok)"><x-icon name="check-circle"/></span><span><span class="stat-value">{{ $sc['active'] ?? 0 }}</span><br><span class="stat-label">Active</span></span></a>
  <a class="card stat" href="{{ route('platform.schools.index', ['status' => 'suspended']) }}" style="color:inherit;text-decoration:none"><span class="stat-icon" style="background:var(--warn-bg);color:var(--warn)"><x-icon name="ban"/></span><span><span class="stat-value">{{ $sc['suspended'] ?? 0 }}</span><br><span class="stat-label">Suspended</span></span></a>
  <a class="card stat" href="{{ route('platform.schools.index', ['status' => 'pending_setup']) }}" style="color:inherit;text-decoration:none"><span class="stat-icon" style="background:var(--info-bg);color:var(--info)"><x-icon name="clock"/></span><span><span class="stat-value">{{ $sc['pending_setup'] ?? 0 }}</span><br><span class="stat-label">Setup pending</span></span></a>
  <a class="card stat" href="{{ route('platform.schools.index', ['status' => 'archived']) }}" style="color:inherit;text-decoration:none"><span class="stat-icon"><x-icon name="lock"/></span><span><span class="stat-value">{{ $sc['archived'] ?? 0 }}</span><br><span class="stat-label">Archived</span></span></a>
  <a class="card stat" href="{{ route('platform.schools.index', ['status' => 'active', 'onboarding' => 'incomplete']) }}" style="color:inherit;text-decoration:none"><span class="stat-icon" style="background:var(--warn-bg);color:var(--warn)"><x-icon name="alert"/></span><span><span class="stat-value">{{ $incomplete }}</span><br><span class="stat-label">Active, onboarding incomplete</span></span></a>
  <div class="card stat"><span class="stat-icon"><x-icon name="cap"/></span><span><span class="stat-value">{{ number_format($students) }}</span><br><span class="stat-label">Active students (all schools)</span></span></div>
  <div class="card stat"><span class="stat-icon"><x-icon name="briefcase"/></span><span><span class="stat-value">{{ number_format($staff) }}</span><br><span class="stat-label">Active staff (all schools)</span></span></div>
  <div class="card stat"><span class="stat-icon"><x-icon name="users"/></span><span><span class="stat-value">{{ number_format($users) }}</span><br><span class="stat-label">Registered users ({{ $platformStaff }} platform staff)</span></span></div>
  <div class="card stat" title="Users whose most recent sign-in falls in the period"><span class="stat-icon"><x-icon name="eye"/></span><span><span class="stat-value">{{ number_format($activeUsers) }}</span><br><span class="stat-label">Users last signed in during period</span></span></div>
  <div class="card stat"><span class="stat-icon"><x-icon name="plus"/></span><span><span class="stat-value">{{ $created }}</span><br><span class="stat-label">Schools created in period</span></span></div>
  <div class="card stat"><span class="stat-icon"><x-icon name="swap"/></span><span><span class="stat-value">{{ $activations }} / {{ $suspensions }}</span><br><span class="stat-label">Re-activations / suspensions in period</span></span></div>
</div>
<p class="small muted mb-2">Stored files across all schools: <strong>{{ $fmt($storage) }}</strong> (measured from disk, cached up to 10 minutes)@if(! is_null($openTickets)) · Open support requests: <a href="{{ route('platform.support.index') }}"><strong>{{ $openTickets }}</strong></a>@endif</p>

<div class="grid grid-main">
  <div class="card"><div class="card-head"><h2>Schools needing attention</h2></div>
    @if(! count($attention))<x-empty icon="check-circle" title="Nothing needs attention" text="No suspended, stalled-setup or administrator-less schools."/>
    @else<ul class="list-plain" style="padding:0 20px">@foreach($attention as $a)<li class="row between"><span><a href="{{ route('platform.schools.show', $a['school']->id) }}"><strong>{{ $a['school']->name }}</strong></a><br><span class="small muted">{{ implode(' · ', $a['reasons']) }}</span></span><x-badge :status="$a['school']->status"/></li>@endforeach</ul>@endif
  </div>
  <div class="card"><div class="card-head"><h2>Recent administrative actions</h2>@if($u->platformCan('audit.view'))<a class="small" href="{{ route('platform.audit') }}">Audit log</a>@endif</div>
    @if(! $u->platformCan('audit.view'))<x-empty icon="lock" title="Not available" text="Your role cannot view the audit log."/>
    @elseif($recent->isEmpty())<x-empty icon="clock" title="No actions yet"/>
    @else<ul class="list-plain" style="padding:0 20px">@foreach($recent as $l)<li><div>{{ $l->summary ?? $l->action }}@if($l->outcome !== 'success') <x-badge type="bad">{{ $l->outcome }}</x-badge>@endif</div><div class="small muted">{{ $l->actor?->name ?? 'System' }} · {{ $l->created_at->diffForHumans() }}</div></li>@endforeach</ul>@endif
  </div>
</div>
@endsection
