@extends('layouts.app')
@section('title', $staff->fullName())
@php view()->share('hideErrorSummary', true); $types = \App\Models\StaffEmployment::TYPES; $stat = \App\Models\StaffEmployment::STATUSES; @endphp
@section('content')
@if($errors->any() && ! old('_form'))<x-alert type="bad"><ul>@foreach($errors->all() as $m)<li>{{ $m }}</li>@endforeach</ul></x-alert>@endif
<div class="breadcrumb"><a href="{{ route('staff.index') }}">Staff</a><span aria-hidden="true">/</span><span aria-current="page">{{ $staff->fullName() }}</span></div>
<div class="card mb-2"><div class="card-body row between">
  <div class="row" style="gap:18px"><x-avatar :initials="$staff->initials()" large/>
    <div><h1>{{ $staff->fullName() }}</h1><div class="row small muted" style="gap:14px;margin-top:4px"><span>{{ $staff->staff_number }}</span><span>{{ $cur?->job_title ?? 'No employment record' }}</span>@if($cur)<x-badge :status="$cur->status"/>@endif</div></div></div>
  @if($canManage)<a class="btn btn-secondary" href="{{ route('staff.edit', $staff->id) }}"><x-icon name="edit"/>Edit</a>@endif
</div></div>

<div data-tabs>
  <div class="tabs" role="tablist" aria-label="Staff sections">
    <button class="tab" role="tab" id="t-overview" aria-controls="overview" aria-selected="true">Overview</button>
    <button class="tab" role="tab" id="t-employment" aria-controls="employment" aria-selected="false" tabindex="-1">Employment</button>
    <button class="tab" role="tab" id="t-documents" aria-controls="documents" aria-selected="false" tabindex="-1">Qualifications &amp; documents</button>
    <button class="tab" role="tab" id="t-assignments" aria-controls="assignments" aria-selected="false" tabindex="-1">Assignments</button>
    @can('audit.view')<button class="tab" role="tab" id="t-activity" aria-controls="activity" aria-selected="false" tabindex="-1">Activity</button>@endcan
  </div>

  <section id="overview" role="tabpanel" aria-labelledby="t-overview">
    <div class="grid grid-2">
      <div class="card"><div class="card-head"><h2>Personal details</h2></div><div class="card-body"><dl class="dl">
        <dt>Gender</dt><dd>{{ $staff->gender ?? '—' }}</dd><dt>Date of birth</dt><dd>{{ $staff->date_of_birth?->format('d M Y') ?? '—' }}</dd>
        <dt>Marital status</dt><dd>{{ $staff->marital_status ?? '—' }}</dd><dt>State of origin</dt><dd>{{ $staff->state_of_origin ?? '—' }}</dd></dl></div></div>
      <div class="card"><div class="card-head"><h2>Contact &amp; account</h2></div><div class="card-body"><dl class="dl">
        <dt>Phone</dt><dd>{{ $staff->phone ?? '—' }}</dd><dt>Email</dt><dd>{{ $staff->email ?? '—' }}</dd><dt>Address</dt><dd>{{ $staff->address ?? '—' }}</dd>
        <dt>Next of kin</dt><dd>{{ $staff->next_of_kin_name ?? '—' }} {{ $staff->next_of_kin_phone }}</dd>
        <dt>Employment status</dt><dd>@if($cur)<x-badge :status="$cur->status"/>@else — @endif</dd>
        <dt>Sign-in account</dt><dd>@if($staff->membership)<x-badge :status="$staff->membership->status">Login {{ $staff->membership->status }}</x-badge> <span class="small muted">{{ $staff->membership->user->email }}</span>@else<span class="muted">No login linked</span>@endif</dd></dl></div></div>
    </div>
    @foreach($customSections as $title => $rows)
      <div class="card"><div class="card-head"><h2>{{ $title }}</h2></div><div class="card-body"><dl class="dl">
        @foreach($rows as $row)<dt>{{ $row['field']->label }}@unless($row['field']->is_active) <span class="badge">Inactive field</span>@endunless</dt>
          <dd>@if($row['field']->type === 'file' && $row['value'] && $canDocs)<a href="{{ route('staff.files', [$staff->id, $row['field']->id]) }}"><x-icon name="file" size="sm"/> {{ $row['text'] }}</a>@else{{ $row['text'] ?? '—' }}@endif</dd>@endforeach
      </dl></div></div>
    @endforeach
  </section>

  <section id="employment" role="tabpanel" aria-labelledby="t-employment" hidden>
    <div class="card"><div class="card-head"><h2>Employment history</h2>
      @if($canManage)
      <x-modal-form form-id="employment" title="Update employment" :action="route('staff.employment.store', $staff->id)" trigger="Update employment" icon="edit" btn="btn btn-secondary" submit="Save change">
        <p class="muted small">This starts a new employment record. The previous one is kept in the history.</p>
        <x-field name="job_title" label="Job title" :value="$cur?->job_title" required/>
        <div class="form-grid">
          <x-field name="status" label="Employment status" type="select" :options="$stat" :value="$cur?->status ?? 'active'" required/>
          <x-field name="employment_type" label="Type" type="select" :options="$types" :value="$cur?->employment_type ?? 'full_time'" required/>
          <x-field name="department_id" label="Department" type="select" blank="None" :options="$departments->pluck('name', 'id')" :value="$cur?->department_id"/>
          <x-field name="staff_category_id" label="Category" type="select" blank="None" :options="$categories->pluck('name', 'id')" :value="$cur?->staff_category_id"/>
          <x-field name="starts_on" label="Effective from" type="date" :value="now()->toDateString()" required max="{{ now()->toDateString() }}"/>
        </div>
        <x-field name="reason" label="Reason for change" required placeholder="e.g. Promoted to Head of Department"/>
      </x-modal-form>@endif</div>
      <div class="card-body">
        <p class="small muted">Employment status is separate from sign-in access: a resigned member of staff keeps their record, and removing someone’s login does not change their employment.</p>
        <ul class="timeline">
        @foreach($staff->employments as $e)
          <li><strong>{{ $e->job_title }}</strong> @if($e->current_marker)<x-badge status="current">Current</x-badge>@endif <x-badge :status="$e->status"/>
            <div class="small muted">{{ $types[$e->employment_type] ?? $e->employment_type }} · {{ $e->department?->name ?? 'No department' }}{{ $e->category ? ' · '.$e->category->name : '' }}</div>
            <div class="small muted">{{ $e->starts_on->format('d M Y') }}{{ $e->ends_on ? ' → '.$e->ends_on->format('d M Y') : ' → present' }}@if($e->reason) · {{ $e->reason }}@endif</div></li>
        @endforeach
        </ul>
      </div></div>
  </section>

  <section id="documents" role="tabpanel" aria-labelledby="t-documents" hidden>
    <div class="card"><div class="card-head"><h2>Qualifications</h2>
      @if($canManage)<x-modal-form form-id="qualification" title="Add a qualification" :action="route('staff.qualifications.store', $staff->id)" trigger="Add" icon="plus" btn="btn btn-secondary" submit="Add qualification">
        <x-field name="title" label="Qualification" required placeholder="e.g. B.Ed Mathematics"/><x-field name="institution" label="Institution"/><x-field name="year_obtained" label="Year" type="number" min="1950" max="{{ now()->year }}"/>
      </x-modal-form>@endif</div>
      <div class="table-wrap"><table class="table"><thead><tr><th>Qualification</th><th>Institution</th><th>Year</th><th></th></tr></thead><tbody>
      @forelse($staff->qualifications as $q)
        <tr><td><strong>{{ $q->title }}</strong></td><td>{{ $q->institution ?? '—' }}</td><td>{{ $q->year_obtained ?? '—' }}</td>
          <td><div class="actions">@if($canManage)<form method="POST" action="{{ route('staff.qualifications.destroy', [$staff->id, $q->id]) }}" data-confirm="Remove the qualification “{{ $q->title }}”?" data-confirm-label="Remove">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm"><x-icon name="trash" size="sm"/>Remove</button></form>@endif</div></td></tr>
      @empty<tr><td colspan="4" class="muted">No qualifications recorded.</td></tr>@endforelse
      </tbody></table></div></div>
    @if($canDocs)
    <div class="card"><div class="card-head"><h2>Documents</h2>
      <x-modal-form form-id="document" :files="true" title="Upload a document" :action="route('staff.documents.store', $staff->id)" trigger="Upload" icon="upload" btn="btn btn-secondary" submit="Upload">
        <x-field name="title" label="Title" required placeholder="e.g. NCE certificate"/>
        <x-field name="document_type" label="Type" type="select" :options="['certificate' => 'Certificate', 'cv' => 'CV / resume', 'id' => 'Identification', 'contract' => 'Contract', 'other' => 'Other']" value="certificate" required/>
        <x-field name="file" label="File" type="file" required accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" help="PDF, image or Word document up to 5 MB. Stored privately — only authorised staff can open it."/>
      </x-modal-form></div>
      <div class="table-wrap"><table class="table"><thead><tr><th>Document</th><th>Type</th><th>Uploaded</th><th></th></tr></thead><tbody>
      @forelse($staff->documents as $d)
        <tr><td><x-icon name="lock" size="sm"/> <strong>{{ $d->title }}</strong><div class="small muted">{{ $d->original_name }} · {{ number_format($d->size / 1024) }} KB</div></td><td>{{ ucfirst($d->document_type) }}</td><td class="small">{{ $d->created_at->format('d M Y') }}<br>{{ $d->uploader?->name }}</td>
          <td><div class="actions"><a class="btn btn-secondary btn-sm" href="{{ route('staff.documents.download', [$staff->id, $d->id]) }}"><x-icon name="download" size="sm"/>Download</a>
            <form method="POST" action="{{ route('staff.documents.destroy', [$staff->id, $d->id]) }}" data-confirm="Permanently delete “{{ $d->title }}”? This cannot be undone." data-confirm-label="Delete">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm"><x-icon name="trash" size="sm"/>Delete</button></form></div></td></tr>
      @empty<tr><td colspan="4"><x-empty icon="file" title="No documents" text="Upload certificates, contracts or ID copies."/></td></tr>@endforelse
      </tbody></table></div></div>
    @endif
  </section>

  <section id="assignments" role="tabpanel" aria-labelledby="t-assignments" hidden>
    <div class="card"><div class="card-head"><h2>Class teacher assignments</h2>
      @if($canManage)<x-modal-form form-id="class-assign" title="Assign as class teacher" :action="route('staff.class-assignments.store', $staff->id)" trigger="Assign" icon="plus" btn="btn btn-secondary" submit="Assign">
        <x-field name="academic_session_id" label="Session" type="select" :options="$sessions->pluck('name', 'id')" :value="$currentSession?->id" required/>
        <x-field name="class_id" label="Class" type="select" blank="Select…" :options="$classes->pluck('name', 'id')" fid="ca-class" required/>
        <div class="field"><label for="ca-arm">Arm</label><select class="input" id="ca-arm" name="class_arm_id" data-arm-for="#ca-class"><option value="">Whole class</option>@foreach($classes as $c)@foreach($c->arms as $a)<option value="{{ $a->id }}" data-class="{{ $c->id }}">{{ $c->name }} — {{ $a->name }}</option>@endforeach @endforeach</select></div>
      </x-modal-form>@endif</div>
      <div class="table-wrap"><table class="table"><thead><tr><th>Class</th><th>Session</th><th></th></tr></thead><tbody>
      @forelse($staff->classAssignments as $a)<tr><td><strong>{{ $a->schoolClass->name }}{{ $a->arm ? ' '.$a->arm->name : '' }}</strong></td><td>{{ $a->session->name }}</td>
        <td><div class="actions">@if($canManage)<form method="POST" action="{{ route('staff.class-assignments.destroy', [$staff->id, $a->id]) }}" data-confirm="Remove this class assignment?" data-confirm-label="Remove">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm">Remove</button></form>@endif</div></td></tr>
      @empty<tr><td colspan="3" class="muted">Not a class teacher.</td></tr>@endforelse
      </tbody></table></div></div>
    <div class="card"><div class="card-head"><h2>Subjects taught</h2>
      @if($canManage)<x-modal-form form-id="subject-assign" title="Assign a subject" :action="route('staff.subject-assignments.store', $staff->id)" trigger="Assign" icon="plus" btn="btn btn-secondary" submit="Assign">
        <x-field name="academic_session_id" label="Session" type="select" :options="$sessions->pluck('name', 'id')" :value="$currentSession?->id" required/>
        <x-field name="subject_id" label="Subject" type="select" blank="Select…" :options="$subjects->pluck('name', 'id')" required/>
        <x-field name="class_id" label="Class" type="select" blank="Select…" :options="$classes->pluck('name', 'id')" required/>
      </x-modal-form>@endif</div>
      <div class="table-wrap"><table class="table"><thead><tr><th>Subject</th><th>Class</th><th>Session</th><th></th></tr></thead><tbody>
      @forelse($staff->subjectAssignments as $a)<tr><td><strong>{{ $a->subject->name }}</strong></td><td>{{ $a->schoolClass->name }}</td><td>{{ $a->session->name }}</td>
        <td><div class="actions">@if($canManage)<form method="POST" action="{{ route('staff.subject-assignments.destroy', [$staff->id, $a->id]) }}" data-confirm="Remove this subject assignment?" data-confirm-label="Remove">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm">Remove</button></form>@endif</div></td></tr>
      @empty<tr><td colspan="4" class="muted">No subjects assigned.</td></tr>@endforelse
      </tbody></table></div></div>
  </section>

  @can('audit.view')
  <section id="activity" role="tabpanel" aria-labelledby="t-activity" hidden>
    <div class="card">@if($activity->isEmpty())<x-empty icon="clock" title="No recorded activity"/>@else<ul class="list-plain" style="padding:0 20px">@foreach($activity as $log)<li><div>{{ $log->summary }}</div><div class="small muted">{{ $log->actor?->name ?? 'System' }} · {{ $log->created_at->format('d M Y, H:i') }}</div></li>@endforeach</ul>@endif</div>
  </section>
  @endcan
</div>
@endsection
