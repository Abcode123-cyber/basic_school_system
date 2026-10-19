@extends('layouts.app')
@section('title', 'Staff')
@section('content')
<x-page-header title="Staff" subtitle="Staff records, employment status and assignments.">
  @can('staff.export')<a class="btn btn-secondary" href="{{ route('export.staff', request()->query()) }}"><x-icon name="download"/>Export CSV</a>@endcan
  @can('staff.manage')<a class="btn" href="{{ route('staff.create') }}"><x-icon name="user-plus"/>Add staff</a>@endcan
</x-page-header>
<div class="card">
  <form method="GET" class="toolbar" data-autosubmit>
    <div class="field search"><label for="q">Search</label><input class="input" type="search" id="q" name="q" value="{{ request('q') }}" placeholder="Name, staff number, phone or email"></div>
    <div class="field"><label for="department_id">Department</label><select class="input" id="department_id" name="department_id"><option value="">All departments</option>@foreach($departments as $d)<option value="{{ $d->id }}" @selected(request('department_id') == $d->id)>{{ $d->name }}</option>@endforeach</select></div>
    <div class="field"><label for="category_id">Category</label><select class="input" id="category_id" name="category_id"><option value="">All categories</option>@foreach($categories as $c)<option value="{{ $c->id }}" @selected(request('category_id') == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
    <div class="field"><label for="status">Employment</label><select class="input" id="status" name="status"><option value="all" @selected(request('status') === 'all')>Any status</option>@foreach(\App\Models\StaffEmployment::STATUSES as $k => $v)<option value="{{ $k }}" @selected(request('status', 'active') === $k)>{{ $v }}</option>@endforeach</select></div>
    <button class="btn btn-secondary"><x-icon name="search" size="sm"/>Search</button>@if($filtered)<a class="btn btn-ghost" href="{{ route('staff.index') }}">Clear</a>@endif
  </form>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Staff member</th><th>Staff no.</th><th>Job title</th><th>Department</th><th>Employment</th><th></th></tr></thead>
    <tbody>
    @forelse($staff as $s)@php $e = $s->currentEmployment; @endphp
      <tr><td><a class="cell-person" href="{{ route('staff.show', $s->id) }}" style="color:inherit;text-decoration:none"><x-avatar :initials="$s->initials()"/><span><span class="name">{{ $s->fullName() }}</span><br><span class="small muted">{{ $s->email ?? $s->phone }}</span></span></a></td>
        <td class="nowrap">{{ $s->staff_number }}</td><td>{{ $e?->job_title ?? '—' }}</td><td>{{ $e?->department?->name ?? '—' }}</td>
        <td>@if($e)<x-badge :status="$e->status"/>@endif</td>
        <td><div class="actions"><a class="btn btn-ghost btn-sm" href="{{ route('staff.show', $s->id) }}">View</a>@can('staff.manage')<a class="btn btn-ghost btn-sm" href="{{ route('staff.edit', $s->id) }}">Edit</a>@endcan</div></td></tr>
    @empty
      <tr><td colspan="6">@if($filtered)<x-empty icon="search" title="No staff match" text="Try different words or clear the filters."/>@else<x-empty icon="briefcase" title="No staff records yet" text="Add the school's staff to keep employment history and documents in one place.">@can('staff.manage')<a class="btn" href="{{ route('staff.create') }}">Add staff</a>@endcan</x-empty>@endif</td></tr>
    @endforelse
    </tbody></table></div>
  @include('partials.pager', ['rows' => $staff])
</div>
@endsection
