@extends('layouts.platform')
@section('title', 'School directory')
@php
  $u = auth()->user(); $types = config('platform.school_types');
  $sortLink = fn ($col, $label) => '<a href="'.e(route('platform.schools.index', array_merge(request()->query(), ['sort' => $col, 'dir' => (request('sort') === $col && request('dir') === 'asc') ? 'desc' : 'asc']))).'">'.$label.(request('sort') === $col ? (request('dir') === 'asc' ? ' ▲' : ' ▼') : '').'</a>';
@endphp
@section('content')
<x-page-header title="School directory" subtitle="Every school registered on the platform.">
  @if($u->platformCan('reports.export'))<a class="btn btn-secondary" href="{{ route('platform.schools.export', request()->query()) }}" title="Contact details are left out unless you add include_contacts=1"><x-icon name="download"/>Export CSV</a>@endif
  @if($u->platformCan('schools.create'))<a class="btn" href="{{ route('platform.schools.create') }}"><x-icon name="plus"/>Add school</a>@endif
</x-page-header>
<div class="card">
  <form method="GET" class="toolbar" data-autosubmit>
    <div class="field search"><label for="q">Search</label><input class="input" type="search" id="q" name="q" value="{{ request('q') }}" placeholder="Name, code, web address, email, phone or city"></div>
    <div class="field"><label for="status">Status</label><select class="input" id="status" name="status"><option value="">Any</option>@foreach(\App\Services\SchoolLifecycle::LABELS as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="field"><label for="type">Type</label><select class="input" id="type" name="type"><option value="">Any</option>@foreach($types as $k => $l)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="field"><label for="onboarding">Onboarding</label><select class="input" id="onboarding" name="onboarding"><option value="">Any</option><option value="complete" @selected(request('onboarding') === 'complete')>Complete</option><option value="incomplete" @selected(request('onboarding') === 'incomplete')>Incomplete</option></select></div>
    <div class="field"><label for="created_from">Created from</label><input class="input" type="date" id="created_from" name="created_from" value="{{ request('created_from') }}"></div>
    <div class="field"><label for="created_to">to</label><input class="input" type="date" id="created_to" name="created_to" value="{{ request('created_to') }}"></div>
    <button class="btn btn-secondary"><x-icon name="search" size="sm"/>Search</button>@if($filtered)<a class="btn btn-ghost" href="{{ route('platform.schools.index') }}">Clear</a>@endif
  </form>
  <div class="table-wrap"><table class="table">
    <caption class="sr-only">Schools</caption>
    <thead><tr><th scope="col">{!! $sortLink('name', 'School') !!}</th><th scope="col">Code / address</th><th scope="col">Administrator</th><th scope="col">Type</th><th scope="col">{!! $sortLink('status', 'Status') !!}</th><th scope="col">{!! $sortLink('students', 'Students') !!}</th><th scope="col">Staff</th><th scope="col">{!! $sortLink('created', 'Created') !!}</th><th scope="col">{!! $sortLink('activity', 'Last activity') !!}</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
    <tbody>
    @forelse($schools as $s)
      <tr>
        <td><a class="cell-person" href="{{ route('platform.schools.show', $s->id) }}" style="color:inherit;text-decoration:none"><x-avatar :initials="$s->initials()"/><span><span class="name">{{ $s->name }}</span><br><span class="small muted">{{ $s->email ?: $s->phone }}</span></span></a></td>
        <td class="small nowrap"><strong>{{ $s->code }}</strong><br><span class="muted">/schools/{{ $s->slug }}</span></td>
        <td class="small">{{ $s->primaryMembership?->user?->name ?? '—' }}<br><span class="muted">{{ $s->primaryMembership?->user?->email }}</span></td>
        <td class="small">{{ $types[$s->school_type] ?? '—' }}</td>
        <td><x-badge :status="$s->status">{{ \App\Services\SchoolLifecycle::LABELS[$s->status] ?? $s->status }}</x-badge></td>
        <td>{{ number_format($s->active_students_count) }}</td><td>{{ number_format($s->active_staff_count) }}</td>
        <td class="small nowrap">{{ $s->created_at->format('d M Y') }}</td>
        <td class="small nowrap">{{ $s->last_activity_at ? \Carbon\Carbon::parse($s->last_activity_at)->diffForHumans() : '—' }}</td>
        <td><div class="actions"><a class="btn btn-ghost btn-sm" href="{{ route('platform.schools.show', $s->id) }}"><x-icon name="eye" size="sm"/>Details</a>@if($u->platformCan('schools.edit'))<a class="btn btn-ghost btn-sm" href="{{ route('platform.schools.edit', $s->id) }}"><x-icon name="edit" size="sm"/>Edit</a>@endif</div></td>
      </tr>
    @empty
      <tr><td colspan="10">@if($filtered)<x-empty icon="search" title="No schools match" text="Try different filters."><a class="btn btn-secondary" href="{{ route('platform.schools.index') }}">Clear filters</a></x-empty>@else<x-empty icon="building" title="No schools yet" text="Add the first school to get started."/>@endif</td></tr>
    @endforelse
    </tbody></table></div>
  @include('partials.pager', ['rows' => $schools])
</div>
@endsection
