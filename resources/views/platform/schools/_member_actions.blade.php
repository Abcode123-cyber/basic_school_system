{{-- Row actions for one member. Expects $school, $m (membership), $roles, $admins (other active admins), $isPrimary, $u (platform user) --}}
@php
  $fid = fn ($a) => $a.'-'.$m->id;
  $others = $admins->where('id', '!=', $m->id);
  $needsReplacement = $isPrimary;
  $replacementField = function () use ($others) { return $others; };
@endphp
<div class="actions">
  @if($m->user->last_login_at === null && $m->status === 'active')
    <form method="POST" action="{{ route('platform.schools.members.resend', [$school->id, $m->id]) }}">@csrf<button class="btn btn-ghost btn-sm">Resend invitation</button></form>
  @endif
  <x-modal-form :form-id="$fid('roles')" :title="'Roles for '.$m->user->name" :action="route('platform.schools.members.roles', [$school->id, $m->id])" method="PUT" trigger="Roles" icon="" submit="Save roles">
    @foreach($roles as $r)<label class="check"><input type="checkbox" name="role_ids[]" value="{{ $r->id }}" @checked($m->roles->contains('id', $r->id))> <span>{{ $r->name }}<br><span class="small muted">{{ $r->description }}</span></span></label>@endforeach
    @if($needsReplacement)<x-field name="replacement_membership_id" label="If removing the administrator role: new primary administrator" type="select" blank="Choose…" :options="$others->mapWithKeys(fn ($o) => [$o->id => $o->user->name])" help="Required only when this person stops being an administrator."/>@endif
    <x-field name="reason" label="Reason (optional)"/>
    @include('platform._password')
  </x-modal-form>
  @if($m->status === 'active' && ! $isPrimary && $m->roles->contains('key', 'administrator'))
    <x-modal-form :form-id="$fid('primary')" :title="'Make '.$m->user->name.' primary administrator'" :action="route('platform.schools.members.primary', [$school->id, $m->id])" trigger="Make primary" icon="" submit="Make primary">
      <p>The primary administrator is the school's designated contact. The current one stays an administrator.</p>
      <x-field name="reason" label="Reason (optional)"/>@include('platform._password')
    </x-modal-form>
  @endif
  <x-modal-form :form-id="$fid('toggle')" :title="($m->status === 'active' ? 'Deactivate ' : 'Reactivate ').$m->user->name" :action="route('platform.schools.members.toggle', [$school->id, $m->id])" method="PATCH" :trigger="$m->status === 'active' ? 'Deactivate' : 'Reactivate'" icon="ban" :danger="$m->status === 'active'" :submit="$m->status === 'active' ? 'Deactivate access' : 'Reactivate access'">
    <p>{{ $m->status === 'active' ? 'They lose access to this school immediately. Their account and other schools are not affected.' : 'They regain the access their roles give them.' }}</p>
    @if($m->status === 'active')
      @if($needsReplacement)<x-field name="replacement_membership_id" label="New primary administrator" type="select" blank="Choose…" :options="$others->mapWithKeys(fn ($o) => [$o->id => $o->user->name])" required help="This person is the primary administrator; someone else must take over."/>@endif
      <x-field name="reason" label="Reason" required/>
    @endif
    @include('platform._password')
  </x-modal-form>
  <x-modal-form :form-id="$fid('remove')" :title="'Remove '.$m->user->name.' from the school'" :action="route('platform.schools.members.remove', [$school->id, $m->id])" method="DELETE" trigger="Remove" icon="trash" :danger="true" submit="Remove from school">
    <p>Removes their membership and roles in <strong>{{ $school->name }}</strong>. <strong>Their account is kept</strong>{{ $otherSchools->has($m->user_id) ? ' (they also belong to '.$otherSchools[$m->user_id]->count().' other school'.($otherSchools[$m->user_id]->count() > 1 ? 's' : '').', which are unaffected)' : '' }}.</p>
    @if($needsReplacement)<x-field name="replacement_membership_id" label="New primary administrator" type="select" blank="Choose…" :options="$others->mapWithKeys(fn ($o) => [$o->id => $o->user->name])" required/>@endif
    <x-field name="reason" label="Reason" required/>@include('platform._password')
  </x-modal-form>
  @if($u->platformCan('recovery.perform') && $m->status === 'active')
    <x-modal-form :form-id="$fid('recover')" :title="'Access recovery for '.$m->user->name" :action="route('platform.schools.members.recover', [$school->id, $m->id])" trigger="Recover access" icon="lock" submit="Send recovery link">
      <p>Sends a single-use link to <strong>{{ $m->user->email }}</strong> so they can choose a new password themselves, and signs out their remembered browsers. You will not see or set a password.</p>
      <x-field name="reason" label="Reason" required/>@include('platform._password')
    </x-modal-form>
  @endif
</div>
