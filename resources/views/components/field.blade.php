@aware(['formId' => null])
@props(['name', 'label', 'type' => 'text', 'value' => null, 'required' => false, 'help' => null, 'options' => [], 'placeholder' => null, 'blank' => null, 'full' => false, 'fid' => null, 'bag' => null])
@php
  $useOld = $formId === null || old('_form') === $formId;
  $dot = rtrim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
  $id = $fid ?: 'f-'.($formId ? $formId.'-' : '').str_replace(['[', ']', '.'], '-', $name);
  $current = $useOld ? old($dot, $value) : $value;
  $err = $useOld ? $errors->first($dot) : null;
  $describedBy = trim(($err ? $id.'-err ' : '').($help ? $id.'-help' : ''));
@endphp
<div {{ $attributes->only('class')->class(['field', 'full' => $full]) }}>
  <label for="{{ $id }}">{{ $label }}@if($required)<span class="req" aria-hidden="true">*</span><span class="sr-only"> (required)</span>@endif</label>
  @if($type === 'select')
    <select id="{{ $id }}" name="{{ $name }}" class="input" @required($required) @if($err) aria-invalid="true" @endif @if($describedBy) aria-describedby="{{ $describedBy }}" @endif>
      @if($blank !== null)<option value="">{{ $blank }}</option>@endif
      @foreach($options as $k => $v)<option value="{{ $k }}" @selected((string) $current === (string) $k)>{{ $v }}</option>@endforeach
    </select>
  @elseif($type === 'textarea')
    <textarea id="{{ $id }}" name="{{ $name }}" class="input" rows="3" @required($required) placeholder="{{ $placeholder }}" @if($err) aria-invalid="true" @endif @if($describedBy) aria-describedby="{{ $describedBy }}" @endif>{{ $current }}</textarea>
  @else
    <input id="{{ $id }}" type="{{ $type }}" name="{{ $name }}" class="input" value="{{ $type === 'password' || $type === 'file' ? '' : $current }}" @required($required) placeholder="{{ $placeholder }}" @if($err) aria-invalid="true" @endif @if($describedBy) aria-describedby="{{ $describedBy }}" @endif {{ $attributes->only(['autocomplete', 'min', 'max', 'step', 'maxlength', 'accept', 'autofocus', 'inputmode', 'readonly']) }}>
  @endif
  @if($help)<div class="field-help" id="{{ $id }}-help">{{ $help }}</div>@endif
  @if($err)<div class="field-error" id="{{ $id }}-err"><x-icon name="alert" size="sm"/>{{ $err }}</div>@endif
</div>
