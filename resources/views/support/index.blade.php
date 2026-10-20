@extends('layouts.app')
@section('title', 'Help & support')
@section('content')
<x-page-header title="Help & support" subtitle="Ask the platform team a question or report a problem.">
  <a class="btn" href="{{ route('help.create') }}"><x-icon name="plus"/>New request</a>
</x-page-header>
@if($contact['email'] || $contact['phone'])<x-alert type="info" title="Platform support:">{{ collect([$contact['email'], $contact['phone']])->filter()->implode(' · ') }}</x-alert>@endif
<div class="card"><div class="table-wrap"><table class="table"><thead><tr><th>#</th><th>Request</th><th>Status</th><th>Opened</th></tr></thead><tbody>
@forelse($tickets as $t)<tr><td>{{ $t->id }}</td><td><a href="{{ route('help.show', $t->id) }}"><strong>{{ $t->subject }}</strong></a><div class="small muted">{{ \App\Models\SupportTicket::CATEGORIES[$t->category] }}</div></td><td><x-badge :status="$t->status">{{ \App\Models\SupportTicket::STATUSES[$t->status] }}</x-badge></td><td class="small">{{ $t->created_at->format('d M Y') }}</td></tr>
@empty<tr><td colspan="4"><x-empty icon="info" title="No requests yet" text="Raise a request if you need help from the platform team."/></td></tr>@endforelse
</tbody></table></div>@include('partials.pager', ['rows' => $tickets])</div>
@endsection
