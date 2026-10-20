@extends('layouts.platform')
@section('title', 'Usage & reports')
@php $u = auth()->user(); $fmt = fn ($b) => $b >= 1048576 ? round($b / 1048576, 1).' MB' : round($b / 1024).' KB';
  $sortLink = fn ($col, $label) => '<a href="'.e(route('platform.usage', array_merge(request()->query(), ['sort' => $col, 'dir' => (request('sort') === $col && request('dir') !== 'desc') ? 'desc' : 'asc']))).'">'.$label.(request('sort') === $col ? (request('dir') === 'desc' ? ' ▼' : ' ▲') : '').'</a>'; @endphp
@section('content')
<x-page-header title="Usage & reports" :subtitle="'How each school uses the platform. Period: '.$label">
  @if($u->platformCan('reports.export'))<a class="btn btn-secondary" href="{{ route('platform.usage.export', request()->query()) }}"><x-icon name="download"/>Export CSV</a>@endif
</x-page-header>
<div class="card">
  <form method="GET" class="toolbar">
    <div class="field search"><label for="q">School</label><input class="input" type="search" id="q" name="q" value="{{ request('q') }}" placeholder="Name or code"></div>
    <div class="field"><label for="days">Period</label><select class="input" id="days" name="days"><option value="">Last 30 days</option>@foreach([7 => 'Last 7 days', 90 => 'Last 90 days', 365 => 'Last 12 months'] as $d => $l)<option value="{{ $d }}" @selected((int) request('days') === $d)>{{ $l }}</option>@endforeach</select></div>
    <div class="field"><label for="from">From</label><input class="input" type="date" id="from" name="from" value="{{ request('from') }}"></div>
    <div class="field"><label for="to">To</label><input class="input" type="date" id="to" name="to" value="{{ request('to') }}"></div>
    <button class="btn btn-secondary">Apply</button>
  </form>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{!! $sortLink('name', 'School') !!}</th><th>Status</th><th>{!! $sortLink('students', 'Active students') !!}</th><th>{!! $sortLink('staff', 'Active staff') !!}</th><th>Members</th><th>{!! $sortLink('created', 'Students added') !!}</th><th>{!! $sortLink('events', 'Events') !!}</th><th>Imports</th><th>{!! $sortLink('signins', 'Members signed in') !!}</th><th>Storage</th><th>{!! $sortLink('activity', 'Last activity') !!}</th></tr></thead>
    <tbody>
    @forelse($schools as $s)
      <tr><td><a href="{{ route('platform.schools.show', $s->id) }}#usage"><strong>{{ $s->name }}</strong></a><div class="small muted">{{ $s->code }}</div></td><td><x-badge :status="$s->status">{{ \App\Services\SchoolLifecycle::LABELS[$s->status] }}</x-badge></td>
        <td>{{ number_format($s->active_students_count) }}</td><td>{{ number_format($s->active_staff_count) }}</td><td>{{ $s->members_count }}</td><td>{{ $s->students_created }}</td><td>{{ $s->events_count }}</td><td>{{ $s->imports_count }}</td><td>{{ $s->signed_in_count }}</td>
        <td class="nowrap">{{ $fmt($storage[$s->id] ?? 0) }}</td><td class="small nowrap">{{ $s->last_activity_at ? \Carbon\Carbon::parse($s->last_activity_at)->diffForHumans() : '—' }}</td></tr>
    @empty<tr><td colspan="11"><x-empty icon="chart" title="No schools match"/></td></tr>@endforelse
    </tbody></table></div>
  @include('partials.pager', ['rows' => $schools])
</div>
<p class="small muted mt-2">“Members signed in” counts each person's most recent sign-in only (no full login history is kept). Storage is measured from files on disk (cached up to 10 minutes). Counts never include another school's records.</p>
@endsection
