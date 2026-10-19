@extends('layouts.app')
@section('title', $guardian->fullName())
@section('content')
@php view()->share('hideErrorSummary', true); @endphp
@if($errors->any() && ! old('_form'))<x-alert type="bad"><ul>@foreach($errors->all() as $m)<li>{{ $m }}</li>@endforeach</ul></x-alert>@endif
<div class="breadcrumb"><a href="{{ route('guardians.index') }}">Guardians</a><span aria-hidden="true">/</span><span aria-current="page">{{ $guardian->fullName() }}</span></div>
<div class="card mb-2"><div class="card-body row between">
  <div class="row" style="gap:18px"><x-avatar :initials="$guardian->initials()" large/><div><h1>{{ $guardian->fullName() }}</h1><div class="small muted">{{ $guardian->phone }}{{ $guardian->phone && $guardian->email ? ' · ' : '' }}{{ $guardian->email }}</div></div></div>
  @can('guardians.manage')<a class="btn btn-secondary" href="{{ route('guardians.edit', $guardian->id) }}"><x-icon name="edit"/>Edit</a>@endcan
</div></div>
<div class="grid grid-main">
  <div class="card"><div class="card-head"><h2>Linked students</h2>
    @can('guardians.manage')
    <x-modal-form form-id="link-student" title="Link to a student" :action="route('guardians.link', $guardian->id)" trigger="Link a student" icon="link" btn="btn" submit="Link student">
      <x-field name="admission_number" label="Student's admission number" required/>
      <x-field name="relationship" label="Relationship" type="select" blank="Select…" :options="array_combine($relationships, $relationships)" required/>
      <label class="check"><input type="checkbox" name="is_primary" value="1"> Primary contact</label>
      <label class="check"><input type="checkbox" name="is_emergency_contact" value="1"> Emergency contact</label>
      <label class="check"><input type="checkbox" name="can_collect_student" value="1"> Authorised to collect the student</label>
      @if($canExceed)<x-field name="exception_reason" label="Reason (only if the student is already at the {{ $limit ?? '' }} guardian limit)" help="Needed only when the limit would be exceeded."/>@endif
    </x-modal-form>@endcan</div>
    <div class="table-wrap"><table class="table"><thead><tr><th>Student</th><th>Class</th><th>Relationship</th><th>Status</th></tr></thead><tbody>
    @forelse($links as $l)
      <tr><td><a href="{{ route('students.show', $l->student_id) }}"><strong>{{ $l->student->fullName() }}</strong></a><div class="small muted">{{ $l->student->admission_number }}</div></td>
        <td>{{ $l->student->currentEnrolment?->placement() ?? '—' }}</td><td>{{ $l->relationship }}</td>
        <td><x-badge :status="$l->status === 'active' ? 'active' : 'inactive'">{{ $l->status === 'active' ? 'Linked' : 'Unlinked' }}</x-badge></td></tr>
    @empty<tr><td colspan="4"><x-empty icon="link" title="Not linked to any student yet"/></td></tr>@endforelse
    </tbody></table></div></div>
  <div class="card"><div class="card-head"><h2>Details</h2></div><div class="card-body"><dl class="dl">
    <dt>Occupation</dt><dd>{{ $guardian->occupation ?? '—' }}</dd><dt>Alt. phone</dt><dd>{{ $guardian->alt_phone ?? '—' }}</dd><dt>Address</dt><dd>{{ $guardian->address ?? '—' }}</dd></dl></div></div>
</div>
@endsection
