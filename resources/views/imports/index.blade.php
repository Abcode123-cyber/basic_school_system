@extends('layouts.app')
@section('title', 'Imports')
@section('content')
<x-page-header title="Student imports" subtitle="Bring in many students at once from a spreadsheet saved as CSV.">
  <a class="btn" href="{{ route('imports.create') }}"><x-icon name="upload"/>New import</a>
</x-page-header>
<div class="card">
  <div class="table-wrap"><table class="table"><thead><tr><th>File</th><th>When</th><th>By</th><th>Rows</th><th>Imported</th><th>Rejected</th><th>Status</th><th></th></tr></thead><tbody>
  @forelse($batches as $b)
    <tr><td><strong>{{ $b->original_name }}</strong></td><td class="small">{{ $b->created_at->format('d M Y, H:i') }}</td><td>{{ $b->user?->name }}</td>
      <td>{{ $b->total_rows }}</td><td>{{ $b->imported_rows }}</td><td>{{ $b->invalid_rows }}</td><td><x-badge :status="$b->status"/></td>
      <td><div class="actions"><a class="btn btn-ghost btn-sm" href="{{ route('imports.show', $b->id) }}">{{ $b->status === 'previewed' ? 'Review' : 'View' }}</a></div></td></tr>
  @empty<tr><td colspan="8"><x-empty icon="upload" title="No imports yet" text="Download the template, fill it in, and upload it here to preview before anything is saved."><a class="btn" href="{{ route('imports.create') }}">Start an import</a></x-empty></td></tr>@endforelse
  </tbody></table></div>
  @include('partials.pager', ['rows' => $batches])
</div>
@endsection
