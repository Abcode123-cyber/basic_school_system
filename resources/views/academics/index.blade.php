@extends('layouts.app')
@section('title', 'Academic structure')
@php $canManage = auth()->user()->can('academics.manage'); $statusOpts = ['active' => 'Active', 'inactive' => 'Inactive']; @endphp
@section('content')
@php view()->share('hideErrorSummary', true); @endphp
<x-page-header title="Academic structure" subtitle="Sessions, terms, classes, arms and the lists other records depend on."/>

<div data-tabs>
  <div class="tabs" role="tablist" aria-label="Academic structure">
    <button class="tab" role="tab" id="t-sessions" aria-controls="sessions" aria-selected="true">Sessions &amp; terms</button>
    <button class="tab" role="tab" id="t-classes" aria-controls="classes" aria-selected="false" tabindex="-1">Classes &amp; arms</button>
    <button class="tab" role="tab" id="t-subjects" aria-controls="subjects" aria-selected="false" tabindex="-1">Subjects</button>
    <button class="tab" role="tab" id="t-staff-setup" aria-controls="staff-setup" aria-selected="false" tabindex="-1">Departments &amp; staff categories</button>
  </div>

  <section id="sessions" role="tabpanel" aria-labelledby="t-sessions">
    @forelse($sessions as $session)
      <div class="card">
        <div class="card-head">
          <div class="row"><h2>{{ $session->name }}</h2>
            @if($session->isCurrent())<x-badge status="current">Current session</x-badge>@endif
            @if($session->status === 'archived')<x-badge status="inactive">Archived</x-badge>@endif
            <span class="muted small">{{ $session->starts_on->format('d M Y') }} – {{ $session->ends_on->format('d M Y') }}</span></div>
          @if($canManage)
          <div class="row">
            @if(! $session->isCurrent() && $session->status === 'active')
              <form method="POST" action="{{ route('academics.sessions.current', $session->id) }}">@csrf<button class="btn btn-secondary btn-sm"><x-icon name="check" size="sm"/>Make current</button></form>
            @endif
            <x-modal-form :form-id="'session-'.$session->id" title="Edit session" :action="route('academics.sessions.update', $session->id)" method="PUT" trigger="Edit session">
              <x-field name="name" label="Name" :value="$session->name" required/>
              <div class="form-grid"><x-field name="starts_on" type="date" label="Starts" :value="$session->starts_on->toDateString()" required/>
              <x-field name="ends_on" type="date" label="Ends" :value="$session->ends_on->toDateString()" required/></div>
              <x-field name="status" type="select" label="Status" :options="['active' => 'Active', 'archived' => 'Archived']" :value="$session->status"/>
            </x-modal-form>
          </div>
          @endif
        </div>
        <div class="table-wrap"><table class="table">
          <thead><tr><th>Term</th><th>Dates</th><th>Status</th>@if($canManage)<th></th>@endif</tr></thead>
          <tbody>
          @forelse($session->terms as $term)
            <tr>
              <td><strong>{{ $term->name }}</strong></td>
              <td class="small">{{ $term->starts_on->format('d M Y') }} – {{ $term->ends_on->format('d M Y') }}</td>
              <td>@if($term->isCurrent())<x-badge status="current">Current term</x-badge>@else<span class="muted small">—</span>@endif</td>
              @if($canManage)<td><div class="actions">
                @if(! $term->isCurrent())<form method="POST" action="{{ route('academics.terms.current', $term->id) }}">@csrf<button class="btn btn-secondary btn-sm">Make current</button></form>@endif
                <x-modal-form :form-id="'term-'.$term->id" title="Edit term" :action="route('academics.terms.update', $term->id)" method="PUT">
                  <x-field name="name" label="Name" :value="$term->name" required/>
                  <div class="form-grid"><x-field name="starts_on" type="date" label="Starts" :value="$term->starts_on->toDateString()" required/>
                  <x-field name="ends_on" type="date" label="Ends" :value="$term->ends_on->toDateString()" required/></div>
                </x-modal-form>
              </div></td>@endif
            </tr>
          @empty
            <tr><td colspan="4" class="muted">No terms yet. Add the first term below.</td></tr>
          @endforelse
          </tbody></table></div>
        @if($canManage)
        <x-form :form-id="'term-add-'.$session->id" :action="route('academics.terms.store', $session->id)" class="add-form">
          <x-field name="name" label="New term" placeholder="e.g. First Term" required/>
          <x-field name="starts_on" type="date" label="Starts" required/>
          <x-field name="ends_on" type="date" label="Ends" required/>
          <button class="btn btn-secondary"><x-icon name="plus" size="sm"/>Add term</button>
          @if(old('_form') === 'term-add-'.$session->id && $errors->any())<div style="flex-basis:100%"><x-alert type="bad" style="margin:0"><ul>@foreach($errors->all() as $m)<li>{{ $m }}</li>@endforeach</ul></x-alert></div>@endif
        </x-form>
        @endif
      </div>
    @empty
      <div class="card"><x-empty icon="calendar" title="No academic sessions yet" text="Create a session first (for example 2025/2026), then add its terms."/></div>
    @endforelse
    @if($canManage)
    <div class="card"><div class="card-head"><h2>Add an academic session</h2></div>
      <x-form form-id="session-add" :action="route('academics.sessions.store')" class="add-form" style="border-top:0">
        <x-field name="name" label="Session name" placeholder="e.g. 2025/2026" required/>
        <x-field name="starts_on" type="date" label="Starts" required/>
        <x-field name="ends_on" type="date" label="Ends" required/>
        <button class="btn"><x-icon name="plus" size="sm"/>Add session</button>
        @if(old('_form') === 'session-add' && $errors->any())<div style="flex-basis:100%"><x-alert type="bad" style="margin:0"><ul>@foreach($errors->all() as $m)<li>{{ $m }}</li>@endforeach</ul></x-alert></div>@endif
      </x-form></div>
    @endif
  </section>

  <section id="classes" role="tabpanel" aria-labelledby="t-classes" hidden>
    <div class="card"><div class="card-head"><h2>Levels</h2><span class="muted small">Optional groupings such as Primary or Junior Secondary</span></div>
      <div class="card-body">
        @forelse($levels as $level)
          @if($canManage)
            <x-modal-form :form-id="'level-'.$level->id" title="Edit level" :action="route('academics.levels.update', $level->id)" method="PUT" :trigger="$level->name" btn="chip" icon="edit">
              <x-field name="name" label="Name" :value="$level->name" required/>
              <x-field name="sort_order" type="number" label="Order" :value="$level->sort_order"/>
            </x-modal-form>
          @else<span class="chip">{{ $level->name }}</span>@endif
        @empty<p class="muted" style="margin:0">No levels defined. You can skip this and add classes directly.</p>@endforelse
      </div>
      @if($canManage)<x-form form-id="level-add" :action="route('academics.levels.store')" class="add-form">
        <x-field name="name" label="New level" placeholder="e.g. Primary" required/>
        <x-field name="sort_order" type="number" label="Order" :value="0"/>
        <button class="btn btn-secondary"><x-icon name="plus" size="sm"/>Add level</button>
        @if(old('_form') === 'level-add' && $errors->any())<div style="flex-basis:100%"><x-alert type="bad" style="margin:0"><ul>@foreach($errors->all() as $m)<li>{{ $m }}</li>@endforeach</ul></x-alert></div>@endif
      </x-form>@endif
    </div>

    <div class="card"><div class="card-head"><h2>Classes and arms</h2><span class="muted small">Order decides which class is "next" when promoting</span></div>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Class</th><th>Level</th><th>Order</th><th>Arms</th><th>Status</th>@if($canManage)<th></th>@endif</tr></thead>
        <tbody>
        @forelse($classes as $class)
          <tr>
            <td><strong>{{ $class->name }}</strong></td>
            <td>{{ $class->level?->name ?? '—' }}</td><td>{{ $class->sort_order }}</td>
            <td>
              @foreach($class->arms as $arm)
                @if($canManage)
                <x-modal-form :form-id="'arm-'.$arm->id" title="Edit arm of {{ $class->name }}" :action="route('academics.arms.update', $arm->id)" method="PUT" :trigger="$arm->name" btn="chip {{ $arm->status !== 'active' ? 'off' : '' }}" icon="edit">
                  <x-field name="name" label="Arm" :value="$arm->name" required/>
                  <x-field name="status" type="select" label="Status" :options="$statusOpts" :value="$arm->status"/>
                </x-modal-form>
                @else<span class="chip {{ $arm->status !== 'active' ? 'off' : '' }}">{{ $arm->name }}</span>@endif
              @endforeach
              @if($canManage)
              <x-modal-form :form-id="'arm-add-'.$class->id" :title="'Add an arm to '.$class->name" :action="route('academics.arms.store', $class->id)" trigger="Arm" btn="chip" icon="plus" submit="Add arm">
                <x-field name="name" label="Arm name" placeholder="e.g. A" required/>
              </x-modal-form>
              @endif
            </td>
            <td><x-badge :status="$class->status"/></td>
            @if($canManage)<td><div class="actions">
              <x-modal-form :form-id="'class-'.$class->id" title="Edit class" :action="route('academics.classes.update', $class->id)" method="PUT">
                <x-field name="name" label="Name" :value="$class->name" required/>
                <x-field name="school_level_id" type="select" label="Level" blank="None" :options="$levels->pluck('name','id')" :value="$class->school_level_id"/>
                <div class="form-grid"><x-field name="sort_order" type="number" label="Order" :value="$class->sort_order" required/>
                <x-field name="status" type="select" label="Status" :options="$statusOpts" :value="$class->status"/></div>
              </x-modal-form></div></td>@endif
          </tr>
        @empty
          <tr><td colspan="6"><x-empty icon="book" title="No classes yet" text="Add your first class, then give it arms such as A and B."/></td></tr>
        @endforelse
        </tbody></table></div>
      @if($canManage)<x-form form-id="class-add" :action="route('academics.classes.store')" class="add-form">
        <x-field name="name" label="New class" placeholder="e.g. JSS 1" required/>
        <x-field name="school_level_id" type="select" label="Level" blank="None" :options="$levels->pluck('name','id')"/>
        <x-field name="sort_order" type="number" label="Order" :value="($classes->max('sort_order') ?? 0) + 1" required help="Lower numbers come first."/>
        <button class="btn"><x-icon name="plus" size="sm"/>Add class</button>
        @if(old('_form') === 'class-add' && $errors->any())<div style="flex-basis:100%"><x-alert type="bad" style="margin:0"><ul>@foreach($errors->all() as $m)<li>{{ $m }}</li>@endforeach</ul></x-alert></div>@endif
      </x-form>@endif
    </div>
  </section>

  <section id="subjects" role="tabpanel" aria-labelledby="t-subjects" hidden>
    @include('academics._simple', ['title' => 'Subjects', 'kind' => 'subject', 'items' => $subjects, 'withCode' => true, 'empty' => 'No subjects yet.', 'noun' => 'subject'])
  </section>

  <section id="staff-setup" role="tabpanel" aria-labelledby="t-staff-setup" hidden>
    @include('academics._simple', ['title' => 'Departments', 'kind' => 'department', 'items' => $departments, 'withCode' => false, 'empty' => 'No departments yet.', 'noun' => 'department'])
    @include('academics._simple', ['title' => 'Staff categories', 'kind' => 'staff-category', 'items' => $categories, 'withCode' => false, 'empty' => 'No staff categories yet (e.g. Teaching, Administrative).', 'noun' => 'category'])
  </section>
</div>
@endsection
