@props(['formId', 'title', 'action', 'method' => 'POST', 'trigger' => 'Edit', 'icon' => 'edit', 'submit' => 'Save', 'btn' => 'btn btn-ghost btn-sm', 'danger' => false, 'files' => false])
@php $open = old('_form') === $formId; @endphp
<button type="button" class="{{ $btn }}" data-dialog-open="dlg-{{ $formId }}">@if($icon)<x-icon :name="$icon" size="sm"/>@endif{{ $trigger }}</button>
<dialog class="modal" id="dlg-{{ $formId }}" aria-labelledby="dlg-{{ $formId }}-title" @if($open) data-autoopen @endif>
  <x-form :form-id="$formId" :action="$action" :method="$method" :files="$files">
    <div class="modal-head"><h2 id="dlg-{{ $formId }}-title">{{ $title }}</h2></div>
    <div class="modal-body">
      @if($open && $errors->any())<x-alert type="bad"><ul>@foreach($errors->all() as $m)<li>{{ $m }}</li>@endforeach</ul></x-alert>@endif
      {{ $slot }}
    </div>
    <div class="modal-foot">
      <button type="button" class="btn btn-secondary" data-dialog-close>Cancel</button>
      <button type="submit" class="btn {{ $danger ? 'btn-danger' : '' }}">{{ $submit }}</button>
    </div>
  </x-form>
</dialog>
