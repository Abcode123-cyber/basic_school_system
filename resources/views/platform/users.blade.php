@extends('layouts.platform')
@section('title', 'Platform users')
@section('content')
@php view()->share('hideErrorSummary', true); @endphp
@if($errors->any() && ! old('_form'))<x-alert type="bad"><ul>@foreach($errors->all() as $m)<li>{{ $m }}</li>@endforeach</ul></x-alert>@endif
<x-page-header title="Platform users" subtitle="People who can administer the platform. This is separate from school roles: nobody gets platform access through a school role.">
  <x-modal-form form-id="staff-add" title="Add platform staff" :action="route('platform.users.store')" trigger="Add platform user" icon="user-plus" btn="btn" submit="Add and invite">
    <x-field name="email" label="Email" type="email" required help="Existing accounts keep their password and school memberships."/><x-field name="name" label="Full name" help="Only for a new account."/>
    <x-field name="role" label="Role" type="select" blank="Select…" :options="collect($roles)->map(fn ($r) => $r['name'].' — '.$r['description'])->all()" required/>
    @include('platform._password')
  </x-modal-form>
</x-page-header>
<div class="card"><div class="table-wrap"><table class="table"><thead><tr><th>Person</th><th>Role</th><th>Last sign-in</th><th></th></tr></thead><tbody>
@foreach($staff as $p)
  <tr><td><div class="cell-person"><x-avatar :initials="strtoupper(substr($p->name,0,1))"/><div><div class="name">{{ $p->name }}@if($p->id === $me) <span class="muted small">(you)</span>@endif</div><div class="small muted">{{ $p->email }}</div></div></div></td>
    <td><x-badge type="info">{{ $roles[$p->platform_role]['name'] ?? $p->platform_role }}</x-badge>@if($p->status !== 'active')<x-badge status="inactive">Account inactive</x-badge>@endif</td><td class="small">{{ $p->last_login_at?->diffForHumans() ?? 'Never' }}</td>
    <td><div class="actions">@if($p->id !== $me)
      <x-modal-form :form-id="'role-'.$p->id" :title="'Role for '.$p->name" :action="route('platform.users.update', $p->id)" method="PUT" trigger="Change role" icon="" submit="Change role">
        <x-field name="role" label="Role" type="select" :options="collect($roles)->map(fn ($r) => $r['name'])->all()" :value="$p->platform_role"/>@include('platform._password')</x-modal-form>
      <x-modal-form :form-id="'link-'.$p->id" :title="'Send access link to '.$p->name" :action="route('platform.users.link', $p->id)" trigger="Send access link" icon="" submit="Send link">
        <p>A single-use link goes to their own email. You never see or set their password.</p><x-field name="reason" label="Reason" required/>@include('platform._password')</x-modal-form>
      <x-modal-form :form-id="'revoke-'.$p->id" :title="'Remove platform access from '.$p->name" :action="route('platform.users.revoke', $p->id)" method="DELETE" trigger="Revoke" icon="ban" :danger="true" submit="Revoke access">
        <p>They lose all platform access. Their account and any school memberships are kept.</p><x-field name="reason" label="Reason" required/>@include('platform._password')</x-modal-form>
    @endif</div></td></tr>
@endforeach</tbody></table></div></div>
<div class="card"><div class="card-head"><h2>What each role can do</h2></div><div class="card-body small">
  @foreach($roles as $key => $r)<p><strong>{{ $r['name'] }}</strong> — {{ $r['description'] }}<br><span class="muted">{{ $r['permissions'] === '*' ? 'Everything' : collect($r['permissions'])->map(fn ($p) => config('platform.permissions')[$p])->implode(' · ') }}</span></p>@endforeach</div></div>
@endsection
