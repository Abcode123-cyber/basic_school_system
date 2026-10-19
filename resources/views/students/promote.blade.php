@extends('layouts.app')
@section('title', 'Promote students')
@php $in = $input; $mode = $in['mode'] ?? 'promote'; @endphp
@section('content')
<x-page-header title="Promote students" subtitle="Move a class forward at the end of a session. Nothing changes until you confirm, and every move keeps the old placement in history."
  :crumbs="['Students' => route('students.index'), 'Promote' => null]"/>
<form method="GET" class="card mb-2"><div class="card-body">
  <div class="steps"><span class="step on">1 · Choose who and where</span><span class="step {{ $rows ? 'on' : '' }}">2 · Review &amp; confirm</span></div>
  <div class="form-grid">
    <div class="field"><label for="from_class">From class</label><select class="input" id="from_class" name="from_class" required><option value="">Select…</option>@foreach($classes as $c)<option value="{{ $c->id }}" @selected(($in['from_class'] ?? '') == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
    <div class="field"><label for="from_arm">From arm (optional)</label><select class="input" id="from_arm" name="from_arm" data-arm-for="#from_class"><option value="">All arms</option>@foreach($classes as $c)@foreach($c->arms as $a)<option value="{{ $a->id }}" data-class="{{ $c->id }}" @selected(($in['from_arm'] ?? '') == $a->id)>{{ $c->name }} — {{ $a->name }}</option>@endforeach @endforeach</select></div>
    <div class="field"><label for="mode">Action</label><select class="input" id="mode" name="mode"><option value="promote" @selected($mode==='promote')>Promote to the next class</option><option value="repeat" @selected($mode==='repeat')>Repeat the same class</option><option value="graduate" @selected($mode==='graduate')>Graduate (leave the school)</option></select></div>
    <div class="field" data-show-when="#mode=promote|repeat"><label for="to_session">New session</label><select class="input" id="to_session" name="to_session"><option value="">Select…</option>@foreach($sessions as $s)<option value="{{ $s->id }}" @selected(($in['to_session'] ?? '') == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
    <div class="field" data-show-when="#mode=promote"><label for="to_class">To class</label><select class="input" id="to_class" name="to_class"><option value="">Select…</option>@foreach($classes as $c)<option value="{{ $c->id }}" @selected(($in['to_class'] ?? '') == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
    <div class="field" data-show-when="#mode=promote|repeat"><label for="arm_mode">Arms</label><select class="input" id="arm_mode" name="arm_mode"><option value="same" @selected(($in['arm_mode'] ?? 'same')==='same')>Keep the same arm name (e.g. A → A)</option><option value="none" @selected(($in['arm_mode'] ?? '')==='none')>No arm</option><option value="specific" @selected(($in['arm_mode'] ?? '')==='specific')>One specific arm</option></select></div>
    <div class="field" data-show-when="#arm_mode=specific"><label for="to_arm">Specific arm</label><select class="input" id="to_arm" name="to_arm" data-arm-for="#to_class"><option value="">Select…</option>@foreach($classes as $c)@foreach($c->arms as $a)<option value="{{ $a->id }}" data-class="{{ $c->id }}" @selected(($in['to_arm'] ?? '') == $a->id)>{{ $c->name }} — {{ $a->name }}</option>@endforeach @endforeach</select></div>
  </div>
  @if($errors->any())<x-alert type="bad"><ul>@foreach($errors->all() as $m)<li>{{ $m }}</li>@endforeach</ul></x-alert>@endif
  <button class="btn">Preview</button>
</div></form>

@if($rows !== null)
<form method="POST" action="{{ route('students.promote.store') }}" class="card" data-confirm="This will move the selected students. Their old placements stay in history. Continue?" data-confirm-label="Confirm">
  @csrf
  @foreach(['from_class','mode','to_session','to_class','arm_mode','to_arm'] as $k)@if(isset($in[$k]))<input type="hidden" name="{{ $k }}" value="{{ $in[$k] }}">@endif @endforeach
  <div class="card-head"><h2>{{ $rows->count() }} students in {{ $fromClassModel->name }}</h2>
    <span class="muted small">@if($mode === 'graduate')They will be marked as graduated.@elseif($toClassModel)→ {{ $toClassModel->name }}{{ $toSessionModel ? ' · '.$toSessionModel->name : '' }}@endif</span></div>
  @if($rows->isEmpty())<x-empty icon="cap" title="No active students in that class" text="Choose a different class or arm."/>
  @else
  @if($rows->contains(fn ($r) => $r['armMissing']))<div style="padding:16px 20px 0"><x-alert type="warn">Some students’ arms do not exist in {{ $toClassModel->name }} (marked below). They will be placed in the class without an arm.</x-alert></div>@endif
  <div class="table-wrap"><table class="table"><thead><tr><th style="width:40px"><input type="checkbox" aria-label="Select all" checked onclick="document.querySelectorAll('.row-check').forEach(c=>c.checked=this.checked)"></th><th>Student</th><th>Currently</th><th>After</th></tr></thead><tbody>
  @foreach($rows as $r)<tr><td><input class="row-check" type="checkbox" name="student_ids[]" value="{{ $r['student']->id }}" checked aria-label="Select {{ $r['student']->fullName() }}"></td>
    <td><span class="name">{{ $r['student']->last_name }}, {{ $r['student']->first_name }}</span> <span class="small muted">{{ $r['student']->admission_number }}</span></td>
    <td>{{ $r['from']->placement() }}</td>
    <td>@if($mode === 'graduate')<x-badge type="info">Graduated</x-badge>@else{{ $toClassModel->name }}{{ $r['arm'] ? ' '.$r['arm']->name : '' }}@if($r['armMissing']) <x-badge type="warn">No matching arm</x-badge>@endif @endif</td></tr>@endforeach
  </tbody></table></div>
  <div class="card-body form-actions"><a class="btn btn-secondary" href="{{ route('students.promote') }}">Start over</a><button class="btn" type="submit">Confirm {{ $mode === 'graduate' ? 'graduation' : ($mode === 'repeat' ? 'repeat' : 'promotion') }}</button></div>
  @endif
</form>
@endif
@endsection
