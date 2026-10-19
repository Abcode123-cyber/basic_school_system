@extends('layouts.app')
@section('title', 'Import review')
@section('content')
@php $done = $batch->status === 'completed'; @endphp
<x-page-header :title="$done ? 'Import complete' : ($batch->status === 'cancelled' ? 'Import cancelled' : 'Review your import')" :subtitle="$batch->original_name" :crumbs="['Imports' => route('imports.index'), 'Review' => null]">
  @if($errorCount)<a class="btn btn-secondary" href="{{ route('imports.errors', $batch->id) }}"><x-icon name="download"/>Download error report</a>@endif
</x-page-header>
<div class="steps"><span class="step">1 · Upload</span><span class="step {{ $batch->status === 'previewed' ? 'on' : '' }}">2 · Review</span><span class="step {{ $done ? 'on' : '' }}">3 · Import</span></div>
<div class="summary-tiles">
  <div class="tile"><span class="muted small">Rows in file</span><b>{{ $batch->total_rows }}</b></div>
  <div class="tile"><span class="muted small">{{ $done ? 'Imported' : 'Ready to import' }}</span><b style="color:var(--ok)">{{ $done ? $batch->imported_rows : $batch->valid_rows }}</b></div>
  <div class="tile"><span class="muted small">{{ $done ? 'Rejected' : 'Will be skipped' }}</span><b style="color:{{ $batch->invalid_rows ? 'var(--bad)' : 'inherit' }}">{{ $batch->invalid_rows }}</b></div>
</div>
@if($batch->status === 'previewed')
  @if($batch->valid_rows > 0)
    <x-alert type="info">Nothing has been saved yet. {{ $batch->valid_rows }} valid {{ \Illuminate\Support\Str::plural('row', $batch->valid_rows) }} will be added.
      @if($batch->invalid_rows) {{ $batch->invalid_rows }} will be skipped (see below). Fix them in your file and import again if needed. @endif</x-alert>
  @else
    <x-alert type="bad">No rows can be imported. Fix the problems below in your file and upload it again.</x-alert>
  @endif
@endif

@if($errorCount)
<div class="card mb-2"><div class="card-head"><h2>Rows with problems ({{ $errorCount }})</h2>@if($errorCount > $rowErrors->count())<span class="muted small">Showing the first {{ $rowErrors->count() }} — the downloaded report has all of them.</span>@endif</div>
  <div class="table-wrap"><table class="table"><thead><tr><th>Row</th><th>Student</th><th>What to fix</th></tr></thead><tbody>
  @foreach($rowErrors as $e)<tr><td class="nowrap"><x-badge type="bad">Row {{ $e->row_number }}</x-badge></td>
    <td>{{ trim(($e->raw['first_name'] ?? '').' '.($e->raw['last_name'] ?? '')) ?: '—' }}<div class="small muted">{{ $e->raw['admission_number'] ?? '' }}</div></td>
    <td><ul style="margin:0;padding-left:18px">@foreach($e->errors as $m)<li>{{ $m }}</li>@endforeach</ul></td></tr>@endforeach
  </tbody></table></div></div>
@elseif($batch->status === 'previewed')
  <div class="card mb-2"><x-empty icon="check-circle" title="Every row passed the checks"/></div>
@endif

@if($batch->status === 'previewed')
<div class="row" style="justify-content:flex-end">
  <form method="POST" action="{{ route('imports.cancel', $batch->id) }}" data-confirm="Cancel this import? Nothing will be added." data-confirm-label="Cancel import">@csrf @method('DELETE')<button class="btn btn-secondary">Cancel import</button></form>
  @if($batch->valid_rows > 0)<form method="POST" action="{{ route('imports.confirm', $batch->id) }}" data-confirm="Import {{ $batch->valid_rows }} students into the school now?" data-confirm-label="Import now">@csrf<button class="btn"><x-icon name="check"/>Import {{ $batch->valid_rows }} {{ \Illuminate\Support\Str::plural('student', $batch->valid_rows) }}</button></form>@endif
</div>
@elseif($done)<a class="btn" href="{{ route('students.index') }}">View students</a>@endif
@endsection
