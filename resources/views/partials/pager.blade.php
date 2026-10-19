{{-- Usage: @include('partials.pager', ['rows' => $paginator]) --}}
@if($rows->total() > 0)
<div class="pager">
  <span>Showing {{ $rows->firstItem() }}–{{ $rows->lastItem() }} of {{ number_format($rows->total()) }}</span>
  {{ $rows->links() }}
</div>
@endif
