<div class="card"><div class="card-head"><h2>{{ $title }}</h2></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Name</th>@if($withCode)<th>Code</th>@endif<th>Status</th>@if($canManage)<th></th>@endif</tr></thead>
    <tbody>
    @forelse($items as $item)
      <tr><td><strong>{{ $item->name }}</strong></td>@if($withCode)<td>{{ $item->code ?? '—' }}</td>@endif<td><x-badge :status="$item->status"/></td>
        @if($canManage)<td><div class="actions">
          <x-modal-form :form-id="$kind.'-'.$item->id" :title="'Edit '.$noun" :action="route('academics.simple.update', [$kind, $item->id])" method="PUT">
            <x-field name="name" label="Name" :value="$item->name" required/>
            @if($withCode)<x-field name="code" label="Code" :value="$item->code"/>@endif
            <x-field name="status" type="select" label="Status" :options="['active' => 'Active', 'inactive' => 'Inactive']" :value="$item->status"/>
          </x-modal-form></div></td>@endif</tr>
    @empty
      <tr><td colspan="4" class="muted">{{ $empty }}</td></tr>
    @endforelse
    </tbody></table></div>
  @if($canManage)<x-form :form-id="$kind.'-add'" :action="route('academics.simple.store', $kind)" class="add-form">
    <x-field name="name" :label="'New '.$noun" required/>
    @if($withCode)<x-field name="code" label="Code (optional)"/>@endif
    <button class="btn btn-secondary"><x-icon name="plus" size="sm"/>Add</button>
    @if(old('_form') === $kind.'-add' && $errors->any())<div style="flex-basis:100%"><x-alert type="bad" style="margin:0"><ul>@foreach($errors->all() as $m)<li>{{ $m }}</li>@endforeach</ul></x-alert></div>@endif
  </x-form>@endif
</div>
