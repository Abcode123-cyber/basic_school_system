@extends('layouts.app')
@section('title', $student->fullName())
@php
  $cur = $student->currentEnrolment;
  view()->share('hideErrorSummary', true);
  $canGuardians = auth()->user()->can('guardians.manage');
  $dupes = session('duplicates');
@endphp
@section('content')
@if($errors->any() && ! old('_form'))<x-alert type="bad"><ul>@foreach($errors->all() as $m)<li>{{ $m }}</li>@endforeach</ul></x-alert>@endif
<div class="breadcrumb"><a href="{{ route('students.index') }}">Students</a><span aria-hidden="true">/</span><span aria-current="page">{{ $student->fullName() }}</span></div>
<div class="card mb-2"><div class="card-body row between">
  <div class="row" style="gap:18px"><x-avatar :initials="$student->initials()" large/>
    <div><h1>{{ $student->fullName() }}</h1>
      <div class="row small muted" style="gap:14px;margin-top:4px"><span>{{ $student->admission_number }}</span><span>{{ $cur ? $cur->placement().' · '.$cur->session->name : 'Not placed in a class' }}</span><x-badge :status="$student->status"/></div></div></div>
  <div class="row">
    @can('students.update')<a class="btn btn-secondary" href="{{ route('students.edit', $student->id) }}"><x-icon name="edit"/>Edit</a>@endcan
    @can('students.status')
      <x-modal-form form-id="status" title="Change status" :action="route('students.status', $student->id)" method="PATCH" trigger="Change status" icon="" btn="btn btn-secondary" submit="Update status">
        <x-field name="status" label="New status" type="select" :options="\App\Models\Student::STATUSES" :value="$student->status" required/>
        <x-field name="reason" label="Reason" required help="Recorded in the audit log. Graduating, withdrawing or transferring out closes the current class placement."/>
      </x-modal-form>
    @endcan
  </div>
</div></div>

<div data-tabs>
  <div class="tabs" role="tablist" aria-label="Student sections">
    <button class="tab" role="tab" id="t-overview" aria-controls="overview" aria-selected="true">Overview</button>
    <button class="tab" role="tab" id="t-guardians" aria-controls="guardians" aria-selected="false" tabindex="-1">Guardians ({{ $activeCount }})</button>
    <button class="tab" role="tab" id="t-history" aria-controls="history" aria-selected="false" tabindex="-1">Class history</button>
    @can('audit.view')<button class="tab" role="tab" id="t-activity" aria-controls="activity" aria-selected="false" tabindex="-1">Activity</button>@endcan
  </div>

  <section id="overview" role="tabpanel" aria-labelledby="t-overview">
    <div class="grid grid-2">
      <div class="card"><div class="card-head"><h2>Personal details</h2></div><div class="card-body"><dl class="dl">
        <dt>Full name</dt><dd>{{ $student->fullName() }}</dd><dt>Gender</dt><dd>{{ $student->gender ?? '—' }}</dd>
        <dt>Date of birth</dt><dd>{{ $student->date_of_birth?->format('d M Y') ?? '—' }}@if($student->date_of_birth) <span class="muted">({{ $student->date_of_birth->age }} yrs)</span>@endif</dd>
        <dt>Date admitted</dt><dd>{{ $student->admitted_on?->format('d M Y') ?? '—' }}</dd>
        <dt>State of origin</dt><dd>{{ $student->state_of_origin ?? '—' }}</dd><dt>Religion</dt><dd>{{ $student->religion ?? '—' }}</dd></dl></div></div>
      <div class="card"><div class="card-head"><h2>Contact</h2></div><div class="card-body"><dl class="dl">
        <dt>Phone</dt><dd>{{ $student->phone ?? '—' }}</dd><dt>Email</dt><dd>{{ $student->email ?? '—' }}</dd><dt>Address</dt><dd>{{ $student->address ?? '—' }}</dd>
        @can('students.update')<dt>Medical notes</dt><dd>{{ $student->medical_notes ?? '—' }}</dd>@endcan</dl></div></div>
    </div>
    @foreach($customSections as $title => $rows)
      <div class="card"><div class="card-head"><h2>{{ $title }}</h2></div><div class="card-body"><dl class="dl">
        @foreach($rows as $row)<dt>{{ $row['field']->label }}@unless($row['field']->is_active) <span class="badge" title="This field was deactivated; the saved value is kept.">Inactive field</span>@endunless</dt>
          <dd>@if($row['field']->type === 'file' && $row['value'])<a href="{{ route('students.files', [$student->id, $row['field']->id]) }}"><x-icon name="file" size="sm"/> {{ $row['text'] }}</a>@else{{ $row['text'] ?? '—' }}@endif</dd>@endforeach
      </dl></div></div>
    @endforeach
  </section>

  <section id="guardians" role="tabpanel" aria-labelledby="t-guardians" hidden>
    <div class="card">
      <div class="card-head"><div><h2>Guardians</h2><span class="small muted">{{ $activeCount }} active{{ $limit === null ? ' · no limit set' : ' of '.$limit.' allowed' }}</span></div>
        @if($canGuardians)
        <x-modal-form form-id="guardian-add" title="Add a guardian" :action="route('students.guardians.store', $student->id)" trigger="Add guardian" icon="plus" btn="btn" submit="Add guardian">
          @if($atLimit)
            <x-alert type="warn">{{ $student->first_name }} already has {{ $activeCount }} active guardians (the limit is {{ $limit }}). @if($canExceed)You may add another only by recording a reason below. @else Unlink a guardian first, or ask someone with permission to approve an exception.@endif</x-alert>
          @endif
          @if($dupes && old('_form') === 'guardian-add')
            <x-alert type="warn" title="A similar guardian already exists in this school.">
              @foreach($dupes as $d)<div>{{ $d['name'] }} · {{ $d['phone'] ?? $d['email'] }}</div>@endforeach
              Choose “Link an existing guardian” to use them, or tick the box at the bottom to create a separate record anyway.
            </x-alert>
          @endif
          <x-field name="mode" label="Guardian" type="select" :options="['existing' => 'Link an existing guardian', 'new' => 'Create a new guardian']" :value="old('mode', 'existing')" fid="sg-mode"/>
          <div data-show-when="#sg-mode=existing">
            <div class="field" data-guardian-search data-url="{{ route('guardians.search') }}"><label for="gs-input">Find guardian</label>
              <input type="search" class="input" id="gs-input" placeholder="Type a name, phone or email" autocomplete="off">
              <input type="hidden" name="guardian_id" value="{{ old('_form') === 'guardian-add' ? old('guardian_id') : '' }}">
              <div class="results" role="listbox" aria-label="Matching guardians"></div><div class="chosen small"></div>
              @if(old('_form') === 'guardian-add' && $errors->has('guardian_id'))<div class="field-error"><x-icon name="alert" size="sm"/>{{ $errors->first('guardian_id') }}</div>@endif</div>
          </div>
          <div data-show-when="#sg-mode=new">
            <div class="form-grid"><x-field name="first_name" label="First name"/><x-field name="last_name" label="Last name"/>
              <x-field name="phone" label="Phone" inputmode="tel"/><x-field name="email" label="Email" type="email"/>
              <x-field name="occupation" label="Occupation"/><x-field name="gender" label="Gender" type="select" blank="Select…" :options="['Male' => 'Male', 'Female' => 'Female']"/>
              <x-field name="address" label="Address" full/></div>
            @if($dupes && old('_form') === 'guardian-add')<label class="check"><input type="checkbox" name="confirm_duplicate" value="1"> Create a separate guardian anyway</label>@endif
          </div>
          <x-field name="relationship" label="Relationship to {{ $student->first_name }}" type="select" blank="Select…" :options="array_combine($relationships, $relationships)" required/>
          <label class="check"><input type="checkbox" name="is_primary" value="1" @checked(old('_form') === 'guardian-add' && old('is_primary'))> Primary contact</label>
          <label class="check"><input type="checkbox" name="is_emergency_contact" value="1" @checked(old('_form') === 'guardian-add' && old('is_emergency_contact'))> Emergency contact</label>
          <label class="check"><input type="checkbox" name="can_collect_student" value="1" @checked(old('_form') === 'guardian-add' && old('can_collect_student'))> Authorised to collect the student</label>
          @if($atLimit && $canExceed)<x-field name="exception_reason" label="Reason for exceeding the limit" required help="Recorded with your name in the audit log."/>@endif
        </x-modal-form>
        @endif
      </div>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Guardian</th><th>Relationship</th><th>Contact</th><th>Roles</th><th>Added by</th><th></th></tr></thead>
        <tbody>
        @forelse($links as $l)
          <tr @if($l->status !== 'active') style="opacity:.6" @endif>
            <td><a class="cell-person" href="{{ route('guardians.show', $l->guardian_id) }}" style="color:inherit;text-decoration:none"><x-avatar :initials="$l->guardian->initials()"/><span class="name">{{ $l->guardian->fullName() }}</span></a></td>
            <td>{{ $l->relationship }}@if($l->status !== 'active')<br><x-badge status="inactive">Unlinked</x-badge>@endif</td>
            <td class="small">{{ $l->guardian->phone ?? '—' }}<br>{{ $l->guardian->email }}</td>
            <td>@if($l->is_primary)<x-badge type="info">Primary</x-badge> @endif @if($l->is_emergency_contact)<x-badge type="warn">Emergency</x-badge> @endif @if($l->can_collect_student)<x-badge type="ok">Can collect</x-badge> @endif
              @if($l->limit_exception && $l->status === 'active')<x-badge type="warn">Limit exception</x-badge><div class="small muted" title="{{ $l->exception_reason }}">“{{ \Illuminate\Support\Str::limit($l->exception_reason, 40) }}” — {{ $l->exceptionGrantor?->name }}</div>@endif</td>
            <td class="small">{{ $l->creator?->name ?? '—' }}<br><span class="muted">{{ $l->created_at->format('d M Y') }}</span></td>
            <td><div class="actions">@if($canGuardians && $l->status === 'active')
              <x-modal-form :form-id="'link-'.$l->id" title="Edit link" :action="route('links.update', $l->id)" method="PUT">
                <x-field name="relationship" label="Relationship" type="select" :options="array_combine($relationships, $relationships)" :value="$l->relationship" required/>
                <label class="check"><input type="checkbox" name="is_primary" value="1" @checked($l->is_primary)> Primary contact</label>
                <label class="check"><input type="checkbox" name="is_emergency_contact" value="1" @checked($l->is_emergency_contact)> Emergency contact</label>
                <label class="check"><input type="checkbox" name="can_collect_student" value="1" @checked($l->can_collect_student)> Authorised to collect the student</label>
              </x-modal-form>
              <form method="POST" action="{{ route('links.deactivate', $l->id) }}" data-confirm="Unlink {{ $l->guardian->fullName() }} from {{ $student->fullName() }}? The link is kept in history and can be restored by linking again." data-confirm-label="Unlink">@csrf @method('PATCH')<button class="btn btn-ghost btn-sm"><x-icon name="x" size="sm"/>Unlink</button></form>
            @endif</div></td>
          </tr>
        @empty
          <tr><td colspan="6"><x-empty icon="users" title="No guardians linked" text="Add a parent or guardian so the school can reach this student's family."/></td></tr>
        @endforelse
        </tbody></table></div>
    </div>
  </section>

  <section id="history" role="tabpanel" aria-labelledby="t-history" hidden>
    <div class="card"><div class="card-head"><h2>Class placement history</h2>
      @can('students.status')@if($student->status === 'active')
      <x-modal-form form-id="transfer" title="Move to a class or arm" :action="route('students.transfer', $student->id)" trigger="{{ $cur ? 'Move class / arm' : 'Place in a class' }}" icon="swap" btn="btn btn-secondary" submit="Move student">
        <p class="muted small">The previous placement is kept in the history below.</p>
        <x-field name="academic_session_id" label="Session" type="select" :options="$sessions->pluck('name', 'id')" :value="$cur?->academic_session_id ?? $currentSession?->id" required/>
        <x-field name="class_id" label="Class" type="select" blank="Select…" :options="$classes->pluck('name', 'id')" :value="$cur?->class_id" fid="tr-class" required/>
        <div class="field"><label for="tr-arm">Arm</label><select class="input" id="tr-arm" name="class_arm_id" data-arm-for="#tr-class"><option value="">No arm</option>
          @foreach($classes as $c)@foreach($c->arms as $a)<option value="{{ $a->id }}" data-class="{{ $c->id }}" @selected($cur?->class_arm_id === $a->id)>{{ $c->name }} — {{ $a->name }}</option>@endforeach @endforeach</select></div>
        <x-field name="reason" label="Reason" required placeholder="e.g. Arm re-balancing, parent request"/>
      </x-modal-form>@endif @endcan</div>
      <div class="card-body">
        @forelse($student->enrolments as $e)
        @if($loop->first)<ul class="timeline">@endif
          <li><strong>{{ $e->placement() }}</strong> <span class="muted">· {{ $e->session->name }}</span> @if($e->current_marker)<x-badge status="current">Current</x-badge>@endif <x-badge type="info">{{ ucfirst($e->change_type) }}</x-badge>
            <div class="small muted">{{ $e->starts_on->format('d M Y') }}{{ $e->ends_on ? ' → '.$e->ends_on->format('d M Y') : ' → present' }}@if($e->reason) · {{ $e->reason }}@endif</div></li>
        @if($loop->last)</ul>@endif
        @empty<x-empty icon="cap" title="No class placement yet" text="This student has not been placed in a class."/>@endforelse
      </div></div>
  </section>

  @can('audit.view')
  <section id="activity" role="tabpanel" aria-labelledby="t-activity" hidden>
    <div class="card">@if($activity->isEmpty())<x-empty icon="clock" title="No recorded activity"/>@else<ul class="list-plain" style="padding:0 20px">@foreach($activity as $log)<li><div>{{ $log->summary }}</div><div class="small muted">{{ $log->actor?->name ?? 'System' }} · {{ $log->created_at->format('d M Y, H:i') }}</div></li>@endforeach</ul>@endif</div>
  </section>
  @endcan
</div>
@endsection
