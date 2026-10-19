@extends('layouts.app')
@section('title', 'Students')
@section('content')
<x-page-header title="Students" subtitle="Search, filter and manage every student in the school.">
  @can('students.export')<a class="btn btn-secondary" href="{{ route('export.students', request()->query()) }}"><x-icon name="download"/>Export CSV</a>@endcan
  @can('students.status')<a class="btn btn-secondary" href="{{ route('students.promote') }}"><x-icon name="arrow-up"/>Promote</a>@endcan
  @can('students.import')<a class="btn btn-secondary" href="{{ route('imports.create') }}"><x-icon name="upload"/>Import</a>@endcan
  @can('students.create')<a class="btn" href="{{ route('students.create') }}"><x-icon name="user-plus"/>Register student</a>@endcan
</x-page-header>
<div class="card">
  <form method="GET" class="toolbar" data-autosubmit>
    <div class="field search"><label for="q">Search</label><input class="input" type="search" id="q" name="q" value="{{ request('q') }}" placeholder="Name, admission number or phone"></div>
    <div class="field"><label for="class_id">Class</label><select class="input" id="class_id" name="class_id"><option value="">All classes</option>@foreach($classes as $c)<option value="{{ $c->id }}" @selected(request('class_id') == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
    <div class="field"><label for="arm_id">Arm</label><select class="input" id="arm_id" name="arm_id"><option value="">All arms</option>@foreach($arms as $a)<option value="{{ $a->id }}" @selected(request('arm_id') == $a->id)>{{ $a->label() }}</option>@endforeach</select></div>
    <div class="field"><label for="status">Status</label><select class="input" id="status" name="status"><option value="all" @selected(request('status') === 'all')>Any status</option>@foreach(\App\Models\Student::STATUSES as $k => $v)<option value="{{ $k }}" @selected(request('status', 'active') === $k)>{{ $v }}</option>@endforeach</select></div>
    <div class="field"><label for="gender">Gender</label><select class="input" id="gender" name="gender"><option value="">Any</option><option @selected(request('gender') === 'Male')>Male</option><option @selected(request('gender') === 'Female')>Female</option></select></div>
    <label class="check" style="margin:0 0 10px"><input type="checkbox" name="no_guardian" value="1" @checked(request()->boolean('no_guardian')) onchange="this.form.submit()"> No guardian</label>
    <button class="btn btn-secondary"><x-icon name="search" size="sm"/>Search</button>
    @if($filtered)<a class="btn btn-ghost" href="{{ route('students.index') }}">Clear</a>@endif
  </form>
  <div class="table-wrap"><table class="table">
    <caption class="sr-only">Students</caption>
    <thead><tr><th scope="col">Student</th><th scope="col">Admission no.</th><th scope="col">Class</th><th scope="col">Guardians</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
    <tbody>
    @forelse($students as $s)
      <tr>
        <td><a href="{{ route('students.show', $s->id) }}" class="cell-person" style="color:inherit;text-decoration:none"><x-avatar :initials="$s->initials()"/><span><span class="name">{{ $s->last_name }}, {{ $s->first_name }}</span>@if($s->gender)<br><span class="small muted">{{ $s->gender }}</span>@endif</span></a></td>
        <td class="nowrap">{{ $s->admission_number }}</td>
        <td>{{ $s->currentEnrolment ? $s->currentEnrolment->placement() : '—' }}@if(! $s->currentEnrolment && $s->status === 'active')<br><span class="small muted">Not placed</span>@endif</td>
        <td>@if($s->active_guardian_links_count)<x-badge type="ok">{{ $s->active_guardian_links_count }}</x-badge>@else<x-badge type="warn">None</x-badge>@endif</td>
        <td><x-badge :status="$s->status"/></td>
        <td><div class="actions"><a class="btn btn-ghost btn-sm" href="{{ route('students.show', $s->id) }}"><x-icon name="eye" size="sm"/>View</a>@can('students.update')<a class="btn btn-ghost btn-sm" href="{{ route('students.edit', $s->id) }}"><x-icon name="edit" size="sm"/>Edit</a>@endcan</div></td>
      </tr>
    @empty
      <tr><td colspan="6">
        @if($filtered)<x-empty icon="search" title="No students match" text="Try different search words or clear the filters."><a class="btn btn-secondary" href="{{ route('students.index') }}">Clear filters</a></x-empty>
        @else<x-empty icon="cap" title="No students yet" text="Register your first student, or import a list from a spreadsheet.">@can('students.create')<a class="btn" href="{{ route('students.create') }}">Register student</a>@endcan</x-empty>@endif
      </td></tr>
    @endforelse
    </tbody></table></div>
  @include('partials.pager', ['rows' => $students])
</div>
@endsection
