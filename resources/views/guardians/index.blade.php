@extends('layouts.app')
@section('title', 'Guardians')
@section('content')
<x-page-header title="Guardians" subtitle="Parents and guardians known to the school. One guardian can be linked to several students.">
  @can('students.export')<a class="btn btn-secondary" href="{{ route('export.guardians') }}"><x-icon name="download"/>Export CSV</a>@endcan
  @can('guardians.manage')<a class="btn" href="{{ route('guardians.create') }}"><x-icon name="plus"/>Add guardian</a>@endcan
</x-page-header>
<div class="card">
  <form method="GET" class="toolbar">
    <div class="field search"><label for="q">Search</label><input class="input" type="search" id="q" name="q" value="{{ request('q') }}" placeholder="Name, phone or email"></div>
    <label class="check" style="margin:0 0 10px"><input type="checkbox" name="unlinked" value="1" @checked(request()->boolean('unlinked')) onchange="this.form.submit()"> Not linked to any student</label>
    <button class="btn btn-secondary"><x-icon name="search" size="sm"/>Search</button>@if($filtered)<a class="btn btn-ghost" href="{{ route('guardians.index') }}">Clear</a>@endif
  </form>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Guardian</th><th>Phone</th><th>Email</th><th>Students</th><th></th></tr></thead>
    <tbody>
    @forelse($guardians as $g)
      <tr><td><a class="cell-person" href="{{ route('guardians.show', $g->id) }}" style="color:inherit;text-decoration:none"><x-avatar :initials="$g->initials()"/><span class="name">{{ $g->fullName() }}</span></a></td>
        <td>{{ $g->phone ?? '—' }}</td><td>{{ $g->email ?? '—' }}</td>
        <td>@if($g->active_links_count)<x-badge type="ok">{{ $g->active_links_count }}</x-badge>@else<x-badge type="warn">None</x-badge>@endif</td>
        <td><div class="actions"><a class="btn btn-ghost btn-sm" href="{{ route('guardians.show', $g->id) }}">View</a>@can('guardians.manage')<a class="btn btn-ghost btn-sm" href="{{ route('guardians.edit', $g->id) }}">Edit</a>@endcan</div></td></tr>
    @empty
      <tr><td colspan="5">@if($filtered)<x-empty icon="search" title="No guardians match" text="Try different words or clear the filters."/>@else<x-empty icon="users" title="No guardians yet" text="Guardians are added from a student's profile or here."/>@endif</td></tr>
    @endforelse
    </tbody></table></div>
  @include('partials.pager', ['rows' => $guardians])
</div>
@endsection
