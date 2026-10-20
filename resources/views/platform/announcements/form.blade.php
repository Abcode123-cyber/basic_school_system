@extends('layouts.platform')
@php $editing = $item->exists; @endphp
@section('title', $editing ? 'Edit announcement' : 'New announcement')
@section('content')
<x-page-header :title="$editing ? 'Edit announcement' : 'New announcement'" :crumbs="['Announcements' => route('platform.announcements.index'), $editing ? 'Edit' : 'New' => null]"/>
<x-form form-id="announcement" :action="$editing ? route('platform.announcements.update', $item->id) : route('platform.announcements.store')" :method="$editing ? 'PUT' : 'POST'">
  <div class="card"><div class="card-body"><div class="form-grid">
    <x-field name="title" label="Title" :value="$item->title" required full/>
    <x-field name="body" label="Message" type="textarea" :value="$item->body" required full/>
    <x-field name="severity" label="Severity" type="select" :options="['info' => 'Information', 'warning' => 'Warning', 'critical' => 'Critical']" :value="$item->severity ?: 'info'"/>
    <x-field name="audience" label="Audience" type="select" :options="['all' => 'All schools', 'selected' => 'Selected schools']" :value="$item->audience ?: 'all'" fid="ann-aud"/>
    <x-field name="starts_at" label="Show from" type="datetime-local" :value="$item->starts_at?->format('Y-m-d\TH:i')" help="Blank = as soon as it is published."/>
    <x-field name="ends_at" label="Show until" type="datetime-local" :value="$item->ends_at?->format('Y-m-d\TH:i')" help="Blank = until archived."/>
    <div class="field full" data-show-when="#ann-aud=selected"><span class="label">Schools</span>
      @if($errors->has('school_ids'))<div class="field-error">{{ $errors->first('school_ids') }}</div>@endif
      <div class="checks">@foreach($schools as $s)<label class="check"><input type="checkbox" name="school_ids[]" value="{{ $s->id }}" @checked(in_array($s->id, (array) old('school_ids', $selected)))> {{ $s->name }}</label>@endforeach</div></div>
  </div><div class="form-actions"><a class="btn btn-secondary" href="{{ route('platform.announcements.index') }}">Cancel</a><button class="btn">{{ $editing ? 'Save changes' : 'Save as draft' }}</button></div></div></div>
</x-form>
@endsection
