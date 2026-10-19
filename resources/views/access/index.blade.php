@extends('layouts.app')
@section('title', 'Users & roles')
@section('content')
@php view()->share('hideErrorSummary', true); $holds = fn (array $perms) => ! array_diff($perms, $mine); @endphp
<x-page-header title="Users &amp; roles" subtitle="Who can sign in to this school, and what they can do."/>
@if($errors->any() && ! old('_form'))<x-alert type="bad"><ul>@foreach($errors->all() as $m)<li>{{ $m }}</li>@endforeach</ul></x-alert>@endif
<div data-tabs>
  <div class="tabs" role="tablist"><button class="tab" role="tab" id="t-members" aria-controls="members" aria-selected="true">Members</button><button class="tab" role="tab" id="t-roles" aria-controls="roles" aria-selected="false" tabindex="-1">Roles</button></div>

  <section id="members" role="tabpanel" aria-labelledby="t-members">
    <div class="card">
      <div class="card-head"><h2>Members ({{ $members->count() }})</h2>
        <x-modal-form form-id="member-add" title="Give someone access" :action="route('access.members.store')" trigger="Add member" icon="user-plus" btn="btn" submit="Add member">
          <x-field name="email" type="email" label="Email address" required help="If this person already has an account, they keep their own password."/>
          <x-field name="name" label="Full name" help="Only needed for a new account."/>
          <x-field name="password" type="password" label="Temporary password" help="Only needed for a new account (10+ characters, letters and numbers). Ask them to change it."/>
          <div class="field"><span class="label">Roles <span class="req">*</span></span>
            @foreach($roles as $r)@php $ok = $holds($r->permissions->pluck('permission')->all()); @endphp
              <label class="check" @if(! $ok) title="You cannot assign this role because it grants permissions you do not hold." @endif><input type="checkbox" name="roles[]" value="{{ $r->id }}" @disabled(! $ok) @checked(in_array($r->id, old('roles', [])))> <span>{{ $r->name }}<br><span class="small muted">{{ $r->description }}</span></span></label>
            @endforeach</div>
        </x-modal-form>
      </div>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Person</th><th>Roles</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @foreach($members as $m)
          <tr><td><div class="cell-person"><x-avatar :initials="strtoupper(substr($m->user->name,0,1))"/><div><div class="name">{{ $m->user->name }}@if($m->id === $me) <span class="muted small">(you)</span>@endif</div><div class="small muted">{{ $m->user->email }}</div></div></div></td>
            <td>@forelse($m->roles as $r)<x-badge type="info">{{ $r->name }}</x-badge> @empty<span class="muted">No role</span>@endforelse</td>
            <td><x-badge :status="$m->status"/></td>
            <td><div class="actions">
              @if($m->id !== $me)
              <x-modal-form :form-id="'member-'.$m->id" :title="'Roles for '.$m->user->name" :action="route('access.members.update', $m->id)" method="PUT" trigger="Roles">
                @foreach($roles as $r)@php $ok = $holds($r->permissions->pluck('permission')->all()); @endphp
                  <label class="check"><input type="checkbox" name="roles[]" value="{{ $r->id }}" @disabled(! $ok) @checked($m->roles->contains('id', $r->id))> <span>{{ $r->name }}<br><span class="small muted">{{ $r->description }}</span></span></label>
                @endforeach
              </x-modal-form>
              <form method="POST" action="{{ route('access.members.toggle', $m->id) }}" data-confirm="{{ $m->status === 'active' ? 'Deactivate '.$m->user->name.'? They will immediately lose access to this school (their other schools are not affected).' : 'Reactivate access for '.$m->user->name.'?' }}" data-confirm-label="{{ $m->status === 'active' ? 'Deactivate' : 'Reactivate' }}">@csrf @method('PATCH')
                <button class="btn btn-secondary btn-sm"><x-icon name="ban" size="sm"/>{{ $m->status === 'active' ? 'Deactivate' : 'Reactivate' }}</button></form>
              @endif
            </div></td></tr>
        @endforeach
        </tbody></table></div>
    </div>
  </section>

  <section id="roles" role="tabpanel" aria-labelledby="t-roles" hidden>
    <div class="card"><div class="card-head"><h2>Roles</h2>
      <x-modal-form form-id="role-add" title="New role" :action="route('access.roles.store')" trigger="New role" icon="plus" btn="btn" submit="Create role">
        <x-field name="name" label="Role name" required/><x-field name="description" label="Description"/>
        @include('access._permissions', ['selected' => old('permissions', []), 'mine' => $mine, 'catalog' => $catalog])
      </x-modal-form></div>
      <div class="table-wrap"><table class="table"><thead><tr><th>Role</th><th>Permissions</th><th></th></tr></thead><tbody>
      @foreach($roles as $r)@php $perms = $r->permissions->pluck('permission')->all(); @endphp
        <tr><td><strong>{{ $r->name }}</strong>@if($r->is_system) <x-badge type="info">System</x-badge>@endif<div class="small muted">{{ $r->description }}</div></td>
          <td class="small">{{ count($perms) }} of {{ count($catalog) }} permissions<details><summary style="cursor:pointer" class="muted">Show</summary><ul style="margin:6px 0 0;padding-left:18px">@foreach($perms as $p)<li>{{ $catalog[$p][0] ?? $p }}</li>@endforeach</ul></details></td>
          <td><div class="actions">@if(! $r->is_system && $holds($perms))
            <x-modal-form :form-id="'role-'.$r->id" :title="'Edit '.$r->name" :action="route('access.roles.update', $r->id)" method="PUT">
              <x-field name="name" label="Role name" :value="$r->name" required/><x-field name="description" label="Description" :value="$r->description"/>
              @include('access._permissions', ['selected' => $perms, 'mine' => $mine, 'catalog' => $catalog])
            </x-modal-form>@endif</div></td></tr>
      @endforeach
      </tbody></table></div></div>
  </section>
</div>
@endsection
