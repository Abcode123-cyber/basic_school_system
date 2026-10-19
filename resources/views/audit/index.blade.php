@extends('layouts.app')
@section('title', 'Audit log')
@section('content')
<x-page-header title="Audit log" subtitle="A permanent record of important administrative actions in this school."/>
<div class="card">
  <form method="GET" class="toolbar" data-autosubmit>
    <div class="field search"><label for="q">Search</label><input class="input" id="q" name="q" value="{{ request('q') }}" placeholder="Search actions or summaries"></div>
    <div class="field"><label for="action">Area</label><select class="input" id="action" name="action"><option value="">All areas</option>@foreach($groups as $g)<option value="{{ $g }}" @selected(request('action') === $g)>{{ ucfirst($g) }}</option>@endforeach</select></div>
    <button class="btn btn-secondary">Filter</button>@if(request()->hasAny(['q','action']))<a class="btn btn-ghost" href="{{ route('audit.index') }}">Clear</a>@endif
  </form>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Details</th></tr></thead>
    <tbody>
    @forelse($logs as $log)
      <tr><td class="nowrap small" title="{{ $log->created_at }}">{{ $log->created_at->format('d M Y, H:i') }}</td>
        <td>{{ $log->actor?->name ?? 'System' }}</td>
        <td><x-badge type="info">{{ $log->action }}</x-badge></td>
        <td>{{ $log->summary }}@if($log->metadata)<details class="small muted"><summary style="cursor:pointer">More</summary><pre style="margin:6px 0 0;white-space:pre-wrap">{{ json_encode($log->metadata, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE) }}</pre></details>@endif</td></tr>
    @empty
      <tr><td colspan="4"><x-empty icon="clock" title="No matching activity" text="Try clearing the filters."/></td></tr>
    @endforelse
    </tbody></table></div>
  @include('partials.pager', ['rows' => $logs])
</div>
@endsection
