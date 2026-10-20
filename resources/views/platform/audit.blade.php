@extends('layouts.platform')
@section('title', 'Audit log')
@section('content')
<x-page-header title="Audit log" subtitle="Platform actions and school activity. Entries are append-only in the application; this is not a tamper-proof ledger.">
  @if(auth()->user()->platformCan('reports.export'))<a class="btn btn-secondary" href="{{ route('platform.audit.export', request()->query()) }}"><x-icon name="download"/>Export CSV</a>@endif
</x-page-header>
<div class="card">
  <form method="GET" class="toolbar">
    <div class="field search"><label for="q">Search</label><input class="input" type="search" id="q" name="q" value="{{ request('q') }}" placeholder="Summary, action, reason, actor, request id"></div>
    <div class="field"><label for="scope">Scope</label><select class="input" id="scope" name="scope"><option value="">All</option><option value="platform" @selected(request('scope') === 'platform')>Platform</option><option value="school" @selected(request('scope') === 'school')>School activity</option></select></div>
    <div class="field"><label for="outcome">Outcome</label><select class="input" id="outcome" name="outcome"><option value="">Any</option>@foreach(['success', 'failed', 'denied'] as $o)<option value="{{ $o }}" @selected(request('outcome') === $o)>{{ ucfirst($o) }}</option>@endforeach</select></div>
    <div class="field"><label for="school_id">School</label><select class="input" id="school_id" name="school_id"><option value="">All schools</option>@foreach($schools as $s)<option value="{{ $s->id }}" @selected(request('school_id') == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
    <div class="field"><label for="action">Action starts with</label><input class="input" id="action" name="action" value="{{ request('action') }}" placeholder="e.g. school."></div>
    <div class="field"><label for="from">From</label><input class="input" type="date" id="from" name="from" value="{{ request('from') }}"></div>
    <div class="field"><label for="to">To</label><input class="input" type="date" id="to" name="to" value="{{ request('to') }}"></div>
    <button class="btn btn-secondary"><x-icon name="search" size="sm"/>Filter</button>@if($filtered)<a class="btn btn-ghost" href="{{ route('platform.audit') }}">Clear</a>@endif
  </form>
  <div class="table-wrap"><table class="table"><thead><tr><th>When</th><th>Actor</th><th>Action</th><th>School</th><th>Details</th><th>Outcome</th></tr></thead><tbody>
  @forelse($logs as $l)
    <tr><td class="small nowrap">{{ $l->created_at->format('d M Y, H:i:s') }}<div class="muted">#{{ $l->id }}</div></td>
      <td>{{ $l->actor?->name ?? 'System' }}<div class="small muted">{{ $l->actor_role ?? ($l->scope === 'school' ? 'school user' : '') }}</div></td>
      <td><x-badge :type="$l->scope === 'platform' ? 'info' : 'neutral'">{{ $l->action }}</x-badge></td>
      <td class="small">{{ $l->school?->name ?? '—' }}</td>
      <td>{{ $l->summary }}@if($l->reason)<div class="small muted">Reason: {{ $l->reason }}</div>@endif
        @if($l->metadata || $l->request_id)<details class="small muted"><summary style="cursor:pointer">More</summary><pre style="margin:6px 0 0;white-space:pre-wrap">{{ json_encode($l->metadata, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE) }}
target: {{ $l->target_type }}#{{ $l->target_id }} · request {{ $l->request_id }} · ip {{ $l->ip_address }}</pre></details>@endif</td>
      <td><x-badge :type="['success' => 'ok', 'failed' => 'bad', 'denied' => 'warn'][$l->outcome]">{{ ucfirst($l->outcome) }}</x-badge></td></tr>
  @empty<tr><td colspan="6"><x-empty icon="clock" title="No matching entries" text="Try clearing the filters."/></td></tr>@endforelse
  </tbody></table></div>
  @include('partials.pager', ['rows' => $logs])
</div>
@endsection
