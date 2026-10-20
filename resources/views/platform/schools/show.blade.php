@extends('layouts.platform')
@section('title', $school->name)
@php
  view()->share('hideErrorSummary', true);
  $u = auth()->user(); $types = config('platform.school_types');
  $admins = $members->filter(fn ($m) => $m->status === 'active' && $m->roles->contains('key', 'administrator'));
  $fmtBytes = fn ($b) => $b >= 1048576 ? round($b / 1048576, 1).' MB' : round($b / 1024, 1).' KB';
  $consequence = ['suspended' => 'Everyone at this school is blocked from using it until it is reactivated. No data is deleted, and platform staff keep access.',
    'archived' => 'The school is closed and hidden from normal use. Every record is kept and it can be restored later.',
    'active' => $school->status === 'pending_setup' ? 'The school becomes available: its administrator and members can sign in.' : ($school->status === 'archived' ? 'The school is restored with all its records and settings exactly as they were.' : 'Access is restored with all data and settings exactly as they were.')];
  $activeGrant = $grants->first(fn ($g) => $g->user_id === $u->id && $g->isActive());
@endphp
@section('content')
@if($errors->any() && ! old('_form'))<x-alert type="bad"><ul>@foreach($errors->all() as $m)<li>{{ $m }}</li>@endforeach</ul></x-alert>@endif
<div class="breadcrumb"><a href="{{ route('platform.schools.index') }}">School directory</a><span aria-hidden="true">/</span><span aria-current="page">{{ $school->name }}</span></div>
<div class="card mb-2"><div class="card-body row between">
  <div class="row" style="gap:18px"><x-avatar :initials="$school->initials()" large/>
    <div><h1>{{ $school->name }}</h1>
      <div class="row small muted" style="gap:12px;margin-top:4px"><strong>{{ $school->code }}</strong><span>/schools/{{ $school->slug }}</span><x-badge :status="$school->status">{{ \App\Services\SchoolLifecycle::LABELS[$school->status] }}</x-badge>
        <x-badge :type="$onboardingState === 'complete' ? 'ok' : 'warn'">Onboarding {{ $onboardingState }}</x-badge></div></div></div>
  <div class="row">
    @if($u->platformCan('schools.edit'))<a class="btn btn-secondary" href="{{ route('platform.schools.edit', $school->id) }}"><x-icon name="edit"/>Edit</a>@endif
    @foreach($actions as $to => [$label, $perm, $needsReason])
      @if($u->platformCan($perm))
        <x-modal-form :form-id="'life-'.$to" :title="$label" :action="route('platform.schools.lifecycle', $school->id)" :trigger="$label" icon="" :btn="in_array($to, ['suspended', 'archived']) ? 'btn btn-danger' : 'btn btn-secondary'" :danger="in_array($to, ['suspended', 'archived'])" :submit="$label">
          <input type="hidden" name="to" value="{{ $to }}">
          <x-alert :type="in_array($to, ['suspended', 'archived']) ? 'warn' : 'info'" title="{{ $school->name }}:">{{ $consequence[$to] }}</x-alert>
          <x-field name="reason" :label="$needsReason ? 'Reason' : 'Note (optional)'" :required="$needsReason" help="Recorded in the audit log with your name."/>
          @include('platform._password')
        </x-modal-form>
      @endif
    @endforeach
    @if($u->platformCan('support.access'))
      @if($activeGrant)
        <a class="btn" href="{{ route('dashboard', $school->slug) }}"><x-icon name="eye"/>Open support session</a>
      @else
        <x-modal-form form-id="support-session" title="Open a read-only support session" :action="route('platform.schools.support-session', $school->id)" trigger="Support session" icon="eye" btn="btn btn-secondary" submit="Start session">
          <p>You will see this school's records <strong>read-only</strong>, as the platform, not as any user. No files, exports or settings. The session ends automatically and is recorded in the audit log with the purpose below.</p>
          <x-field name="purpose" label="Purpose" type="textarea" required help="e.g. Investigating ticket #12: class lists not showing."/>
          <x-field name="minutes" label="Duration" type="select" :options="[30 => '30 minutes', 60 => '1 hour', 120 => '2 hours', 240 => '4 hours']" :value="60"/>
          @include('platform._password')
        </x-modal-form>
      @endif
    @endif
  </div>
</div></div>

<div data-tabs>
  <div class="tabs" role="tablist" aria-label="School sections">
    @foreach(['overview' => 'Overview', 'identity' => 'Identity & contact', 'access' => 'Administrators & access', 'academics' => 'Academic configuration', 'statistics' => 'Statistics', 'settings' => 'Settings & branding', 'lifecycle' => 'Lifecycle', 'usage' => 'Usage & storage', 'activity' => 'School activity', 'audit' => 'Admin audit', 'onboarding' => 'Onboarding checks', 'support' => 'Support'] as $k => $l)
      <button class="tab" role="tab" id="t-{{ $k }}" aria-controls="{{ $k }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" @if(! $loop->first) tabindex="-1" @endif>{{ $l }}</button>
    @endforeach
  </div>

  <section id="overview" role="tabpanel" aria-labelledby="t-overview">
    <div class="grid grid-4 mb-2">
      <div class="card stat"><span class="stat-icon"><x-icon name="cap"/></span><span><span class="stat-value">{{ number_format($stats['students_active']) }}</span><br><span class="stat-label">Active students</span></span></div>
      <div class="card stat"><span class="stat-icon"><x-icon name="briefcase"/></span><span><span class="stat-value">{{ number_format($stats['staff_active']) }}</span><br><span class="stat-label">Active staff</span></span></div>
      <div class="card stat"><span class="stat-icon"><x-icon name="users"/></span><span><span class="stat-value">{{ $stats['members_active'] }}</span><br><span class="stat-label">Active members</span></span></div>
      <div class="card stat"><span class="stat-icon"><x-icon name="clock"/></span><span><span class="stat-value" style="font-size:1.05rem">{{ $usage['last_activity'] ? \Carbon\Carbon::parse($usage['last_activity'])->diffForHumans() : 'None yet' }}</span><br><span class="stat-label">Last recorded activity</span></span></div>
    </div>
    <div class="grid grid-2">
      <div class="card"><div class="card-head"><h2>Summary</h2></div><div class="card-body"><dl class="dl">
        <dt>Type</dt><dd>{{ $types[$school->school_type] ?? '—' }}</dd><dt>Levels</dt><dd>{{ implode(', ', $school->education_levels ?? []) ?: '—' }}</dd>
        <dt>Primary administrator</dt><dd>{{ $school->primaryMembership?->user?->name ?? '—' }} <span class="muted small">{{ $school->primaryMembership?->user?->email }}</span></dd>
        <dt>Created</dt><dd>{{ $school->created_at->format('d M Y') }}</dd><dt>Current session</dt><dd>{{ $currentSession?->name ?? '—' }}{{ $currentTerm ? ' · '.$currentTerm->name : '' }}</dd></dl></div></div>
      <div class="card"><div class="card-head"><h2>Needs attention</h2></div><div class="card-body">
        @php $issues = collect($checks)->where('ok', false)->where('required', true); @endphp
        @if($issues->isEmpty())<p class="muted" style="margin:0"><x-icon name="check-circle" style="color:var(--ok)"/> All required setup checks pass.</p>
        @else<ul style="margin:0;padding-left:18px">@foreach($issues as $i)<li>{{ $i['label'] }} — <span class="muted">{{ $i['hint'] }}</span></li>@endforeach</ul>@endif</div></div>
    </div>
  </section>

  <section id="identity" role="tabpanel" aria-labelledby="t-identity" hidden>
    <div class="card"><div class="card-head"><h2>Identity & contact</h2>@if($u->platformCan('schools.edit'))<a class="btn btn-secondary btn-sm" href="{{ route('platform.schools.edit', $school->id) }}">Edit</a>@endif</div><div class="card-body"><dl class="dl">
      <dt>Name</dt><dd>{{ $school->name }}</dd><dt>Short name</dt><dd>{{ $school->short_name ?? '—' }}</dd><dt>Code</dt><dd>{{ $school->code }}</dd><dt>Web address</dt><dd>/schools/{{ $school->slug }}</dd>
      <dt>Motto</dt><dd>{{ $school->motto ?? '—' }}</dd><dt>Email</dt><dd>{{ $school->email ?? '—' }}</dd><dt>Phone</dt><dd>{{ $school->phone ?? '—' }}</dd>
      <dt>Address</dt><dd>{{ collect([$school->address, $school->city, $school->state])->filter()->implode(', ') ?: '—' }}</dd><dt>Website</dt><dd>{{ $school->website ?? '—' }}</dd></dl></div></div>
  </section>

  <section id="access" role="tabpanel" aria-labelledby="t-access" hidden>
    <div class="card"><div class="card-head"><div><h2>Members ({{ $members->count() }})</h2><span class="small muted">Removing a membership never deletes the person's account.</span></div>
      @if($u->platformCan('members.manage'))
      <x-modal-form form-id="member-invite" title="Invite a member to {{ $school->name }}" :action="route('platform.schools.members.invite', $school->id)" trigger="Invite / add member" icon="user-plus" btn="btn" submit="Send invitation">
        @if($admins->isEmpty())<x-alert type="warn">This school has <strong>no active administrator</strong>. Appointing one is an access recovery: it needs the recovery permission and a reason.</x-alert>@endif
        <x-field name="email" label="Email address" type="email" required help="An existing account keeps its password; a new one gets a single-use setup link."/>
        <x-field name="name" label="Full name" help="Only needed for a new account."/>
        <div class="field"><span class="label">Roles <span class="req">*</span></span>@foreach($roles as $r)<label class="check"><input type="checkbox" name="role_ids[]" value="{{ $r->id }}" @checked($r->key === 'administrator' && ! old('role_ids'))> {{ $r->name }}</label>@endforeach</div>
        @if($admins->isEmpty())<x-field name="reason" label="Reason for the recovery" required/>@else<x-field name="reason" label="Reason (optional)"/>@endif
        @include('platform._password')
      </x-modal-form>@endif</div>
      <div class="table-wrap"><table class="table"><thead><tr><th>Person</th><th>Roles</th><th>Status</th><th>Last sign-in</th><th>Also in</th>@if($u->platformCan('members.manage'))<th></th>@endif</tr></thead><tbody>
      @forelse($members as $m)@php $isPrimary = $school->primary_membership_id === $m->id; @endphp
        <tr><td><div class="cell-person"><x-avatar :initials="strtoupper(substr($m->user->name,0,1))"/><div><div class="name">{{ $m->user->name }}</div><div class="small muted">{{ $m->user->email }}</div></div></div>
            @if($isPrimary)<x-badge type="info">Primary administrator</x-badge>@endif @if($m->user->last_login_at === null)<x-badge type="warn">Invitation not used yet</x-badge>@endif</td>
          <td>@forelse($m->roles as $r)<x-badge type="info">{{ $r->name }}</x-badge> @empty<span class="muted">No role</span>@endforelse</td>
          <td><x-badge :status="$m->status"/></td>
          <td class="small">{{ $m->user->last_login_at?->diffForHumans() ?? 'Never' }}</td>
          <td class="small">{{ isset($otherSchools[$m->user_id]) ? $otherSchools[$m->user_id]->map(fn ($o) => $o->school->name)->implode(', ') : '—' }}</td>
          @if($u->platformCan('members.manage'))<td>@include('platform.schools._member_actions')</td>@endif</tr>
      @empty<tr><td colspan="6"><x-empty icon="users" title="No members"/></td></tr>@endforelse
      </tbody></table></div></div>
  </section>

  <section id="academics" role="tabpanel" aria-labelledby="t-academics" hidden>
    <div class="grid grid-2">
      <div class="card"><div class="card-head"><h2>Sessions & terms</h2></div><div class="card-body">
        @forelse($sessions as $s)<div class="mb-1"><strong>{{ $s->name }}</strong> @if($s->current_marker)<x-badge status="current">Current</x-badge>@endif <span class="small muted">{{ $s->starts_on->format('d M Y') }} – {{ $s->ends_on->format('d M Y') }}</span>
          <div class="small muted">{{ $s->terms->pluck('name')->implode(', ') ?: 'No terms' }}</div></div>@empty<p class="muted">No sessions defined.</p>@endforelse</div></div>
      <div class="card"><div class="card-head"><h2>Classes</h2></div><div class="card-body">
        @forelse($classes as $c)<span class="chip" style="cursor:default">{{ $c->name }} · {{ $c->arms_count }} {{ \Illuminate\Support\Str::plural('arm', $c->arms_count) }}</span>@empty<p class="muted">No classes defined.</p>@endforelse
        <p class="small muted mt-2">{{ $stats['subjects'] }} subjects · {{ $stats['departments'] }} departments · {{ $stats['custom_fields'] }} active custom fields · {{ $stats['roles'] }} roles</p></div></div>
    </div>
    <p class="small muted">This view is read-only: academic decisions belong to the school. Ask the school administrator, or open a support session to inspect records.</p>
  </section>

  <section id="statistics" role="tabpanel" aria-labelledby="t-statistics" hidden>
    <div class="summary-tiles">
      @foreach(['students_total' => 'Students (all)', 'students_active' => 'Students (active)', 'students_unplaced' => 'Active, not in a class', 'guardians' => 'Guardians', 'guardian_links' => 'Active guardian links', 'guardian_exceptions' => 'Limit exceptions', 'staff_total' => 'Staff records', 'staff_active' => 'Active staff', 'imports_total' => 'Imports', 'imports_with_rejections' => 'Imports with rejected rows'] as $k => $l)
        <div class="tile"><span class="muted small">{{ $l }}</span><b>{{ number_format($stats[$k]) }}</b></div>@endforeach
    </div>
  </section>

  <section id="settings" role="tabpanel" aria-labelledby="t-settings" hidden>
    <div class="card"><div class="card-head"><h2>Settings & branding</h2></div><div class="card-body"><dl class="dl">
      <dt>Brand colour</dt><dd><span style="display:inline-block;width:18px;height:18px;border-radius:4px;background:{{ $school->primary_color }};vertical-align:middle;border:1px solid var(--line)"></span> {{ $school->primary_color }}</dd>
      <dt>Logo</dt><dd>{{ $school->logo_path ? 'Uploaded' : 'Not uploaded' }}</dd><dt>Time zone</dt><dd>{{ $school->timezone }}</dd>
      <dt>Guardian limit</dt><dd>{{ $guardianLimit === null ? 'Unlimited' : $guardianLimit.' per student' }} <span class="muted small">(the school controls this)</span></dd></dl></div></div>
  </section>

  <section id="lifecycle" role="tabpanel" aria-labelledby="t-lifecycle" hidden>
    <div class="card"><div class="card-head"><h2>Lifecycle history</h2><span class="small muted">Valid next states: {{ collect(\App\Services\SchoolLifecycle::allowedFrom($school->status))->map(fn ($t) => \App\Services\SchoolLifecycle::LABELS[$t])->implode(', ') ?: 'none' }}</span></div>
      <div class="table-wrap"><table class="table"><thead><tr><th>When</th><th>Change</th><th>By</th><th>Reason</th></tr></thead><tbody>
      @foreach($history as $h)<tr><td class="small nowrap">{{ $h->created_at->format('d M Y, H:i') }}</td><td>{{ $h->from_status ? \App\Services\SchoolLifecycle::LABELS[$h->from_status].' → ' : '' }}<strong>{{ \App\Services\SchoolLifecycle::LABELS[$h->to_status] }}</strong></td><td>{{ $h->actor?->name ?? 'System' }}</td><td>{{ $h->reason ?? '—' }}</td></tr>@endforeach
      </tbody></table></div></div>
  </section>

  <section id="usage" role="tabpanel" aria-labelledby="t-usage" hidden>
    <form method="GET" class="card mb-2"><div class="toolbar" style="border-radius:var(--radius)">
      <div class="field"><label for="days2">Period</label><select class="input" id="days2" name="days" onchange="this.form.submit()">@foreach([7 => 'Last 7 days', 30 => 'Last 30 days', 90 => 'Last 90 days', 365 => 'Last 12 months'] as $d => $l)<option value="{{ $d }}" @selected((int) request('days', 30) === $d)>{{ $l }}</option>@endforeach</select></div>
      <span class="small muted" style="align-self:center">{{ $label }}</span></div></form>
    <div class="summary-tiles">
      @foreach(['students_created' => 'Students added', 'staff_created' => 'Staff added', 'guardians_created' => 'Guardians added', 'events' => 'Audit events', 'imports' => 'Imports run', 'users_signed_in' => 'Members last signed in during period'] as $k => $l)<div class="tile"><span class="muted small">{{ $l }}</span><b>{{ number_format($usage[$k]) }}</b></div>@endforeach
      <div class="tile"><span class="muted small">Stored files (measured)</span><b>{{ $fmtBytes($storage) }}</b></div>
    </div>
    <p class="small muted">Sign-in figures use each person's most recent sign-in only; the application does not keep a full login history. Storage is measured from files on disk and cached for up to 10 minutes.</p>
  </section>

  <section id="activity" role="tabpanel" aria-labelledby="t-activity" hidden>
    <div class="card"><div class="card-head"><h2>Recent school activity</h2><span class="small muted">What people inside the school did (the school's own audit trail)</span></div>
      @if($schoolActivity->isEmpty())<x-empty icon="clock" title="No activity yet"/>@else<ul class="list-plain" style="padding:0 20px">@foreach($schoolActivity as $l)<li><div><x-badge type="info">{{ $l->action }}</x-badge></div><div class="small muted">{{ $l->actor?->name ?? 'System' }} · {{ $l->created_at->format('d M Y, H:i') }}</div></li>@endforeach</ul>@endif
      <p class="small muted" style="padding:0 20px 14px">Action types only — names and record details stay inside the school. Use a support session to look at records.</p></div>
  </section>

  <section id="audit" role="tabpanel" aria-labelledby="t-audit" hidden>
    <div class="card"><div class="card-head"><h2>Platform administration history</h2>@if($u->platformCan('audit.view'))<a class="small" href="{{ route('platform.audit', ['school_id' => $school->id]) }}">Open in audit log</a>@endif</div>
      @if(is_null($platformAudit))<x-empty icon="lock" title="Not available" text="Your role cannot view the audit log."/>
      @elseif($platformAudit->isEmpty())<x-empty icon="clock" title="No platform actions yet"/>
      @else<ul class="list-plain" style="padding:0 20px">@foreach($platformAudit as $l)<li><div>{{ $l->summary ?? $l->action }} @if($l->outcome !== 'success')<x-badge type="bad">{{ $l->outcome }}</x-badge>@endif</div><div class="small muted">{{ $l->actor?->name ?? 'System' }}{{ $l->actor_role ? ' ('.$l->actor_role.')' : '' }} · {{ $l->created_at->format('d M Y, H:i') }}@if($l->reason) · “{{ $l->reason }}”@endif</div></li>@endforeach</ul>@endif</div>
  </section>

  <section id="onboarding" role="tabpanel" aria-labelledby="t-onboarding" hidden>
    <div class="grid grid-2">
      <div class="card"><div class="card-head"><h2>Provisioning steps</h2>@if($u->platformCan('members.manage') && $school->primaryMembership)<form method="POST" action="{{ route('platform.schools.retry-invitation', $school->id) }}">@csrf<button class="btn btn-secondary btn-sm">Resend setup invitation</button></form>@endif</div>
        <ul class="list-plain" style="padding:0 20px">@foreach($steps as $st)<li class="row between"><span>{{ $st['label'] }}@if($st['message'])<br><span class="small muted">{{ $st['message'] }}</span>@endif</span><x-badge :type="['done' => 'ok', 'failed' => 'bad', 'pending' => 'warn'][$st['status']]">{{ ucfirst($st['status']) }}</x-badge></li>@endforeach</ul></div>
      <div class="card"><div class="card-head"><h2>Readiness checks</h2></div>
        <ul class="list-plain" style="padding:0 20px">@foreach($checks as $c)<li class="row between"><span>{{ $c['label'] }}@if(! $c['ok'] && $c['hint'])<br><span class="small muted">{{ $c['hint'] }}</span>@endif</span>
          <x-badge :type="$c['ok'] ? 'ok' : ($c['required'] ? 'bad' : 'warn')">{{ $c['ok'] ? 'OK' : ($c['required'] ? 'Required' : 'Missing') }}</x-badge></li>@endforeach</ul></div>
    </div>
  </section>

  <section id="support" role="tabpanel" aria-labelledby="t-support" hidden>
    <div class="card"><div class="card-head"><h2>Support requests</h2>@if($u->platformCan('support.manage'))<a class="small" href="{{ route('platform.support.index', ['school_id' => $school->id, 'status' => 'all']) }}">All requests</a>@endif</div>
      @if(is_null($tickets))<x-empty icon="lock" title="Not available" text="Your role cannot view support requests."/>
      @elseif($tickets->isEmpty())<x-empty icon="check-circle" title="No support requests from this school"/>
      @else<div class="table-wrap"><table class="table"><thead><tr><th>#</th><th>Subject</th><th>Priority</th><th>Status</th><th>Opened</th></tr></thead><tbody>@foreach($tickets as $t)<tr><td>{{ $t->id }}</td><td><a href="{{ route('platform.support.show', $t->id) }}">{{ $t->subject }}</a></td><td>{{ \App\Models\SupportTicket::PRIORITIES[$t->priority] }}</td><td><x-badge :status="$t->status"/></td><td class="small">{{ $t->created_at->format('d M Y') }}</td></tr>@endforeach</tbody></table></div>@endif</div>
    <div class="card"><div class="card-head"><h2>Support sessions</h2></div>
      @if($grants->isEmpty())<x-empty icon="eye" title="No support sessions" text="Read-only sessions opened on this school are listed here."/>
      @else<div class="table-wrap"><table class="table"><thead><tr><th>Who</th><th>Purpose</th><th>Window</th><th>State</th><th></th></tr></thead><tbody>@foreach($grants as $g)<tr><td>{{ $g->user->name }}</td><td class="small">{{ $g->purpose }}</td><td class="small nowrap">until {{ $g->expires_at->format('d M, H:i') }}</td>
        <td>@if($g->revoked_at)<x-badge status="inactive">Ended early</x-badge>@elseif($g->isActive())<x-badge status="active">Active</x-badge>@else<x-badge status="inactive">Expired</x-badge>@endif</td>
        <td>@if($g->isActive() && ($g->user_id === $u->id || $u->platform_role === 'owner'))<form method="POST" action="{{ route('platform.support-session.revoke', $g->id) }}" data-confirm="End this support session now?" data-confirm-label="End session">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm">End now</button></form>@endif</td></tr>@endforeach</tbody></table></div>@endif</div>
  </section>
</div>
@endsection
