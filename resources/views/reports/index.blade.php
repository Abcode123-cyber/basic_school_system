@extends('layouts.app')
@section('title', 'Reports')
@section('content')
<x-page-header title="Reports" subtitle="Live counts from your records."/>
@isset($byClass)
<div class="grid grid-4 mb-2">
  <div class="card stat"><span class="stat-icon"><x-icon name="cap"/></span><span><span class="stat-value">{{ $byStatus['active'] ?? 0 }}</span><br><span class="stat-label">Active students</span></span></div>
  <div class="card stat"><span class="stat-icon" style="background:var(--warn-bg);color:var(--warn)"><x-icon name="alert"/></span><span><span class="stat-value">{{ $unplaced }}</span><br><span class="stat-label">Active, not in a class</span></span></div>
  <div class="card stat"><span class="stat-icon" style="background:var(--warn-bg);color:var(--warn)"><x-icon name="users"/></span><span><span class="stat-value">{{ $noGuardian }}</span><br><span class="stat-label">Without a guardian</span></span></div>
  <div class="card stat"><span class="stat-icon"><x-icon name="shield"/></span><span><span class="stat-value">{{ $exceptions }}</span><br><span class="stat-label">Guardian-limit exceptions</span></span></div>
</div>
<div class="card mb-2"><div class="card-head"><h2>Active students by class and arm</h2>@can('students.export')<a class="btn btn-secondary btn-sm" href="{{ route('export.students') }}"><x-icon name="download" size="sm"/>Export students</a>@endcan</div>
  <div class="table-wrap"><table class="table"><thead><tr><th>Class</th><th>Arm</th><th>Boys</th><th>Girls</th><th>Total</th></tr></thead><tbody>
  @forelse($byClass as $r)<tr><td>{{ $r->class }}</td><td>{{ $r->arm ?? '—' }}</td><td>{{ $r->males }}</td><td>{{ $r->females }}</td><td><strong>{{ $r->total }}</strong></td></tr>
  @empty<tr><td colspan="5"><x-empty icon="chart" title="No enrolled students yet"/></td></tr>@endforelse
  @if($byClass->isNotEmpty())<tr><td colspan="2"><strong>Total</strong></td><td><strong>{{ $byClass->sum('males') }}</strong></td><td><strong>{{ $byClass->sum('females') }}</strong></td><td><strong>{{ $byClass->sum('total') }}</strong></td></tr>@endif
  </tbody></table></div></div>
<div class="card mb-2"><div class="card-head"><h2>Students by status</h2></div><div class="card-body">@forelse($byStatus as $s => $n)<span class="chip" style="cursor:default">{{ \App\Models\Student::STATUSES[$s] ?? $s }}: <strong>{{ $n }}</strong></span>@empty<span class="muted">No students yet.</span>@endforelse</div></div>
@endisset
@isset($byDepartment)
<div class="card"><div class="card-head"><h2>Active staff by department</h2>@can('staff.export')<a class="btn btn-secondary btn-sm" href="{{ route('export.staff') }}"><x-icon name="download" size="sm"/>Export staff</a>@endcan</div>
  <div class="table-wrap"><table class="table"><thead><tr><th>Department</th><th>Staff</th></tr></thead><tbody>
  @forelse($byDepartment as $r)<tr><td>{{ $r->department }}</td><td><strong>{{ $r->total }}</strong></td></tr>@empty<tr><td colspan="2"><x-empty icon="briefcase" title="No active staff"/></td></tr>@endforelse
  </tbody></table></div></div>
@endisset
@if(! isset($byClass) && ! isset($byDepartment))<div class="card"><x-empty icon="chart" title="No reports available" text="Your role does not include any report data."/></div>@endif
@endsection
