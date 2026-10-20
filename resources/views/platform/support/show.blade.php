@extends('layouts.platform')
@section('title', 'Request #'.$ticket->id)
@php view()->share('hideErrorSummary', false); @endphp
@section('content')
<x-page-header :title="'#'.$ticket->id.' · '.$ticket->subject" :crumbs="['Support requests' => route('platform.support.index'), '#'.$ticket->id => null]">
  @if($canAccess)
  <x-modal-form form-id="ticket-session" title="Open a read-only support session" :action="route('platform.schools.support-session', $ticket->school_id)" trigger="Inspect school (read-only)" icon="eye" btn="btn btn-secondary" submit="Start session">
    <input type="hidden" name="support_ticket_id" value="{{ $ticket->id }}">
    <p>Read-only view of <strong>{{ $ticket->school->name }}</strong>, linked to this request and recorded in the audit log.</p>
    <x-field name="purpose" label="Purpose" type="textarea" required :value="'Investigating support request #'.$ticket->id"/>
    <x-field name="minutes" label="Duration" type="select" :options="[30 => '30 minutes', 60 => '1 hour', 120 => '2 hours', 240 => '4 hours']" :value="60"/>
    @include('platform._password')
  </x-modal-form>@endif
</x-page-header>
<div class="grid grid-main">
  <div>
    <div class="card"><div class="card-head"><h2>Conversation</h2></div><div class="card-body">
      <ul class="timeline">@foreach($ticket->events as $e)
        <li><strong>{{ $e->actor?->name ?? 'System' }}</strong> <span class="muted small">{{ $e->actor_side === 'platform' ? 'platform' : 'school' }} · {{ $e->created_at->format('d M Y, H:i') }}</span>
          @if($e->type === 'internal_note')<x-badge type="warn">Internal note — not visible to the school</x-badge>@elseif(in_array($e->type, ['status', 'assignment']))<x-badge type="info">{{ ucfirst($e->type) }}</x-badge>@endif
          <div style="white-space:pre-wrap">{{ $e->body }}</div></li>@endforeach</ul></div></div>
    @if($ticket->status !== 'closed')
    <x-form form-id="reply" :action="route('platform.support.reply', $ticket->id)" class="card"><div class="card-body">
      <x-field name="body" label="Write a response" type="textarea" required/>
      <div class="field"><span class="label">Visible to</span><label class="check"><input type="radio" name="kind" value="message" checked> The school (it will see this)</label><label class="check"><input type="radio" name="kind" value="internal_note"> Platform staff only (internal note)</label></div>
      <div class="form-actions"><button class="btn">Post</button></div></div></x-form>
    @endif
  </div>
  <div>
    <div class="card"><div class="card-head"><h2>Details</h2></div><div class="card-body"><dl class="dl">
      <dt>School</dt><dd><a href="{{ route('platform.schools.show', $ticket->school_id) }}">{{ $ticket->school->name }}</a></dd><dt>Raised by</dt><dd>{{ $ticket->reporter?->name ?? '—' }}</dd><dt>Opened</dt><dd>{{ $ticket->created_at->format('d M Y, H:i') }}</dd></dl>
      <x-form form-id="ticket-update" :action="route('platform.support.update', $ticket->id)" method="PUT" class="mt-2">
        <x-field name="status" label="Status" type="select" :options="\App\Models\SupportTicket::STATUSES" :value="$ticket->status"/>
        <x-field name="priority" label="Priority" type="select" :options="\App\Models\SupportTicket::PRIORITIES" :value="$ticket->priority"/>
        <x-field name="category" label="Category" type="select" :options="\App\Models\SupportTicket::CATEGORIES" :value="$ticket->category"/>
        <x-field name="assigned_to" label="Assigned to" type="select" blank="Unassigned" :options="$staff->pluck('name', 'id')" :value="$ticket->assigned_to"/>
        <x-field name="resolution" label="Resolution" type="textarea" :value="$ticket->resolution" help="Required to resolve or close."/>
        <button class="btn" style="width:100%">Update request</button></x-form></div></div>
    <div class="card"><div class="card-head"><h2>Recent activity at this school</h2></div>
      <ul class="list-plain" style="padding:0 20px">@forelse($recentAudit as $l)<li class="small"><div>{{ $l->summary ?? $l->action }}</div><div class="muted">{{ $l->actor?->name ?? 'System' }} · {{ $l->created_at->diffForHumans() }}</div></li>@empty<li class="muted small">No activity.</li>@endforelse</ul></div>
  </div>
</div>
@endsection
