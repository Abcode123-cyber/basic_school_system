@extends('layouts.app')
@section('title', 'Request #'.$ticket->id)
@section('content')
<x-page-header :title="'#'.$ticket->id.' · '.$ticket->subject" :crumbs="['Help & support' => route('help.index'), '#'.$ticket->id => null]"><x-badge :status="$ticket->status">{{ \App\Models\SupportTicket::STATUSES[$ticket->status] }}</x-badge></x-page-header>
<div class="card"><div class="card-body"><ul class="timeline">@foreach($ticket->events as $e)<li><strong>{{ $e->actor?->name ?? 'System' }}</strong> <span class="muted small">{{ $e->actor_side === 'platform' ? 'Platform support' : 'Your school' }} · {{ $e->created_at->format('d M Y, H:i') }}</span><div style="white-space:pre-wrap">{{ $e->body }}</div></li>@endforeach</ul>
  @if($ticket->resolution)<x-alert type="ok" title="Resolution:">{{ $ticket->resolution }}</x-alert>@endif</div></div>
@if($ticket->status !== 'closed')<x-form form-id="reply" :action="route('help.reply', $ticket->id)" class="card"><div class="card-body"><x-field name="body" label="Add a message" type="textarea" required/><div class="form-actions"><button class="btn">Send</button></div></div></x-form>@endif
@endsection
