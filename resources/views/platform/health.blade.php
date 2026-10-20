@extends('layouts.platform')
@section('title', 'Health & backups')
@php $u = auth()->user(); $badge = ['ok' => ['ok', 'OK'], 'warn' => ['warn', 'Warning'], 'bad' => ['bad', 'Problem'], 'unknown' => ['neutral', 'Cannot verify']]; @endphp
@section('content')
<x-page-header title="Health & backups" subtitle="Only checks the application can really perform. “Cannot verify” means exactly that — it is not a pass."/>
<div class="card mb-2"><div class="card-head"><h2>System checks</h2></div><ul class="list-plain" style="padding:0 20px">
@foreach($checks as [$name, $status, $detail])<li class="row between"><span><strong>{{ $name }}</strong><br><span class="small muted">{{ $detail }}</span></span><x-badge :type="$badge[$status][0]">{{ $badge[$status][1] }}</x-badge></li>@endforeach</ul></div>
<div class="card mb-2"><div class="card-head"><h2>Recent application errors</h2><span class="small muted">From storage/logs/laravel.log; paths removed</span></div>
  @if(empty($recentErrors))<x-empty icon="check-circle" title="No recent errors found in the log"/>@else<ul class="list-plain" style="padding:0 20px">@foreach($recentErrors as $e)<li class="small"><span class="muted">{{ $e['at'] }}</span> {{ $e['message'] }}</li>@endforeach</ul>@endif</div>
<div class="card"><div class="card-head"><h2>Backup records</h2>
  @if($u->platformCan('backups.record'))
  <x-modal-form form-id="backup" title="Record a backup" :action="route('platform.health.backups')" trigger="Record a backup" icon="plus" btn="btn btn-secondary" submit="Save record">
    <p class="small muted">This keeps a log of a backup <strong>you took</strong> (cPanel, mysqldump, host snapshot…). It does not create or verify a backup.</p>
    <x-field name="taken_at" label="When" type="datetime-local" :value="now()->format('Y-m-d\TH:i')" required/>
    <div class="form-grid"><x-field name="kind" label="What" type="select" :options="['database' => 'Database', 'files' => 'Private files', 'full' => 'Database + files']" value="full"/>
      <x-field name="status" label="Result" type="select" :options="['success' => 'Succeeded', 'failed' => 'Failed']" value="success"/></div>
    <x-field name="location" label="Where it is stored"/><x-field name="size_mb" label="Size (MB)" type="number" step="any" min="0"/><x-field name="note" label="Note"/>
  </x-modal-form>@endif</div>
  <div class="table-wrap"><table class="table"><thead><tr><th>Taken</th><th>What</th><th>Result</th><th>Stored</th><th>Recorded by</th></tr></thead><tbody>
  @forelse($backups as $b)<tr><td class="small nowrap">{{ $b->taken_at->format('d M Y H:i') }}</td><td>{{ ucfirst($b->kind) }}</td><td><x-badge :type="$b->status === 'success' ? 'ok' : 'bad'">{{ ucfirst($b->status) }}</x-badge></td><td class="small">{{ $b->location ?? '—' }}{{ $b->size_bytes ? ' · '.round($b->size_bytes / 1048576, 1).' MB' : '' }}</td><td class="small">{{ $b->recorder?->name }}</td></tr>
  @empty<tr><td colspan="5"><x-empty icon="alert" title="No backups recorded" text="Back up the database and storage/app/private regularly (see docs/DEPLOYMENT.md), then record each one here."/></td></tr>@endforelse
  </tbody></table></div></div>
@endsection
