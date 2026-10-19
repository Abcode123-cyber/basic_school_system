@extends('layouts.platform')
@section('title', 'Schools')
@section('content')
<x-page-header title="Schools" subtitle="Every school workspace on this platform.">
  <a class="btn" href="{{ route('platform.schools.create') }}"><x-icon name="plus"/>Add school</a>
</x-page-header>
<div class="card">
  <div class="table-wrap"><table class="table">
    <thead><tr><th>School</th><th>Web address</th><th>Members</th><th>Students</th><th>Status</th><th></th></tr></thead>
    <tbody>
    @forelse($schools as $s)
      <tr>
        <td><div class="cell-person"><x-avatar :initials="$s->initials()"/><span class="name">{{ $s->name }}</span></div></td>
        <td class="small">/schools/{{ $s->slug }}</td>
        <td>{{ $s->memberships_count }}</td><td>{{ $s->students_count }}</td>
        <td><x-badge :status="$s->status"/></td>
        <td><div class="actions">
          <form method="POST" action="{{ route('platform.schools.status', $s->id) }}" data-confirm="{{ $s->status === 'active' ? 'Suspend '.$s->name.'? Nobody in this school will be able to sign in to it until it is reactivated.' : 'Reactivate '.$s->name.'?' }}" data-confirm-label="{{ $s->status === 'active' ? 'Suspend school' : 'Reactivate' }}">
            @csrf @method('PATCH')<button class="btn btn-secondary btn-sm">{{ $s->status === 'active' ? 'Suspend' : 'Reactivate' }}</button>
          </form></div></td>
      </tr>
    @empty
      <tr><td colspan="6"><x-empty icon="building" title="No schools yet" text="Add the first school to get started."/></td></tr>
    @endforelse
    </tbody></table></div>
</div>
@endsection
