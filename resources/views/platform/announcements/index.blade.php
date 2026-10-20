@extends('layouts.platform')
@section('title', 'Announcements')
@section('content')
<x-page-header title="Announcements" subtitle="Banners shown inside school workspaces. In-app only: delivery by email or SMS is not part of this release."><a class="btn" href="{{ route('platform.announcements.create') }}"><x-icon name="plus"/>New announcement</a></x-page-header>
<div class="card"><div class="table-wrap"><table class="table"><thead><tr><th>Title</th><th>Audience</th><th>Window</th><th>State</th><th></th></tr></thead><tbody>
@forelse($items as $a)@php $st = $a->effectiveState(); @endphp
  <tr><td><strong>{{ $a->title }}</strong> <x-badge :type="['info' => 'info', 'warning' => 'warn', 'critical' => 'bad'][$a->severity]">{{ ucfirst($a->severity) }}</x-badge><div class="small muted">{{ \Illuminate\Support\Str::limit($a->body, 90) }}</div></td>
    <td class="small">{{ $a->audience === 'all' ? 'All schools' : $a->schools->count().' selected: '.$a->schools->pluck('name')->take(3)->implode(', ').($a->schools->count() > 3 ? '…' : '') }}</td>
    <td class="small nowrap">{{ $a->starts_at?->format('d M Y H:i') ?? '—' }}<br>→ {{ $a->ends_at?->format('d M Y H:i') ?? 'no end' }}</td>
    <td><x-badge :type="['live' => 'ok', 'scheduled' => 'info', 'draft' => 'neutral', 'expired' => 'warn', 'archived' => 'neutral'][$st]">{{ ucfirst($st) }}</x-badge></td>
    <td><div class="actions">@if($a->status !== 'archived')<a class="btn btn-ghost btn-sm" href="{{ route('platform.announcements.edit', $a->id) }}">Edit</a>@endif
      @if($a->status === 'draft')<form method="POST" action="{{ route('platform.announcements.publish', $a->id) }}" data-confirm="Publish “{{ $a->title }}”? It becomes visible to {{ $a->audience === 'all' ? 'every school' : 'the selected schools' }} straight away." data-confirm-label="Publish">@csrf<button class="btn btn-secondary btn-sm">Publish</button></form>@endif
      @if($a->status !== 'archived')<form method="POST" action="{{ route('platform.announcements.archive', $a->id) }}" data-confirm="Archive this announcement and remove it from schools?" data-confirm-label="Archive">@csrf<button class="btn btn-ghost btn-sm">Archive</button></form>@endif</div></td></tr>
@empty<tr><td colspan="5"><x-empty icon="info" title="No announcements yet" text="Create one to show a notice to schools."/></td></tr>@endforelse
</tbody></table></div>@include('partials.pager', ['rows' => $items])</div>
@endsection
