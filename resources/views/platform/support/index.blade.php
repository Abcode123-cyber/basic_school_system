@extends('layouts.platform')
@section('title', 'Support requests')
@section('content')
<x-page-header title="Support requests" subtitle="Questions and problems raised by schools."/>
<div class="card">
  <form method="GET" class="toolbar" data-autosubmit>
    <div class="field search"><label for="q">Search</label><input class="input" type="search" id="q" name="q" value="{{ request('q') }}" placeholder="Subject or description"></div>
    <div class="field"><label for="status">Status</label><select class="input" id="status" name="status"><option value="open_all" @selected(request('status', 'open_all') === 'open_all')>Open &amp; in progress</option><option value="all" @selected(request('status') === 'all')>Any</option>@foreach(\App\Models\SupportTicket::STATUSES as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="field"><label for="priority">Priority</label><select class="input" id="priority" name="priority"><option value="">Any</option>@foreach(\App\Models\SupportTicket::PRIORITIES as $k => $l)<option value="{{ $k }}" @selected(request('priority') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="field"><label for="school_id">School</label><select class="input" id="school_id" name="school_id"><option value="">All</option>@foreach($schools as $s)<option value="{{ $s->id }}" @selected(request('school_id') == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
    <div class="field"><label for="assigned">Assigned</label><select class="input" id="assigned" name="assigned"><option value="">Anyone</option><option value="me" @selected(request('assigned') === 'me')>Me</option><option value="none" @selected(request('assigned') === 'none')>Unassigned</option></select></div>
    <button class="btn btn-secondary">Filter</button>@if($filtered)<a class="btn btn-ghost" href="{{ route('platform.support.index') }}">Clear</a>@endif
  </form>
  <div class="table-wrap"><table class="table"><thead><tr><th>#</th><th>Request</th><th>School</th><th>Priority</th><th>Status</th><th>Assigned</th><th>Opened</th></tr></thead><tbody>
  @forelse($tickets as $t)<tr><td>{{ $t->id }}</td><td><a href="{{ route('platform.support.show', $t->id) }}"><strong>{{ $t->subject }}</strong></a><div class="small muted">{{ \App\Models\SupportTicket::CATEGORIES[$t->category] }} · {{ $t->reporter?->name }}</div></td>
    <td><a href="{{ route('platform.schools.show', $t->school_id) }}">{{ $t->school->name }}</a></td>
    <td><x-badge :type="['low' => 'neutral', 'normal' => 'info', 'high' => 'warn', 'urgent' => 'bad'][$t->priority]">{{ \App\Models\SupportTicket::PRIORITIES[$t->priority] }}</x-badge></td><td><x-badge :status="$t->status">{{ \App\Models\SupportTicket::STATUSES[$t->status] }}</x-badge></td>
    <td class="small">{{ $t->assignee?->name ?? '—' }}</td><td class="small nowrap">{{ $t->created_at->diffForHumans() }}</td></tr>
  @empty<tr><td colspan="7"><x-empty icon="check-circle" title="No requests match" text="Nothing waiting for the current filters."/></td></tr>@endforelse
  </tbody></table></div>
  @include('partials.pager', ['rows' => $tickets])
</div>
@endsection
