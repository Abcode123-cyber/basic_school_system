<div class="field"><span class="label">Permissions <span class="req">*</span></span>
  @if($errors->has('permissions'))<div class="field-error">{{ $errors->first('permissions') }}</div>@endif
  <div class="checks">
  @foreach($catalog as $key => [$label, $help])
    @php $held = in_array($key, $mine, true); @endphp
    <label class="check" @if(! $held) title="You do not hold this permission, so you cannot grant it." @endif><input type="checkbox" name="permissions[]" value="{{ $key }}" @checked(in_array($key, $selected, true)) @disabled(! $held && ! in_array($key, $selected, true))> <span>{{ $label }}<br><span class="small muted">{{ $help }}</span></span></label>
  @endforeach
  </div></div>
