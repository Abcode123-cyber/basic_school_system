{{-- Renders configured custom fields as native-looking inputs. $sections: collection of sections with ->fields; $values: keyed by field id; $filesRoute: name of the private-file route; $profileId --}}
@foreach($sections as $section)
  <div class="form-section">
    <h3>{{ $section->title }}</h3>
    <div class="form-grid">
    @foreach($section->fields as $f)
      @php $v = $values->get($f->id); $name = "cf[{$f->id}]"; $dot = "cf.{$f->id}"; $err = $errors->first($dot) ?: $errors->first("{$dot}.*"); $opts = $f->options->pluck('value', 'value')->all(); @endphp
      @if($f->type === 'multiselect')
        @php $sel = old($dot, $v?->value_json ?? []); @endphp
        <div class="field full"><span class="label">{{ $f->label }}@if($f->is_required)<span class="req" aria-hidden="true">*</span>@endif</span>
          <div class="checks">@foreach($opts as $o)<label class="check"><input type="checkbox" name="{{ $name }}[]" value="{{ $o }}" @checked(in_array($o, (array) $sel, true))> {{ $o }}</label>@endforeach</div>
          @if($f->help_text)<div class="field-help">{{ $f->help_text }}</div>@endif
          @if($err)<div class="field-error"><x-icon name="alert" size="sm"/>{{ $err }}</div>@endif</div>
      @elseif($f->type === 'checkbox')
        @php $on = old($dot, $v?->value_text === '1'); @endphp
        <div class="field full"><label class="check"><input type="checkbox" name="{{ $name }}" value="1" @checked($on)> <span>{{ $f->label }}@if($f->is_required)<span class="req" aria-hidden="true">*</span>@endif</span></label>
          @if($f->help_text)<div class="field-help">{{ $f->help_text }}</div>@endif
          @if($err)<div class="field-error"><x-icon name="alert" size="sm"/>{{ $err }}</div>@endif</div>
      @elseif($f->type === 'file')
        <div>
          <x-field :name="$name" :label="$f->label" type="file" :required="$f->is_required && ! $v" :help="$f->help_text ?: 'PDF, image or Word document up to 5 MB. Stored privately.'" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"/>
          @if($v?->file_name && isset($filesRoute, $profileId))<div class="small" style="margin:-8px 0 12px"><x-icon name="file" size="sm"/> Current file: <a href="{{ route($filesRoute, [$profileId, $f->id]) }}">{{ $v->file_name }}</a></div>@endif
        </div>
      @else
        @php $val = match ($f->type) { 'number' => $v ? rtrim(rtrim((string) $v->value_number, '0'), '.') : null, 'date' => $v?->value_date?->toDateString(), default => $v?->value_text }; @endphp
        <x-field :name="$name" :label="$f->label" :type="['text' => 'text', 'textarea' => 'textarea', 'number' => 'number', 'date' => 'date', 'select' => 'select'][$f->type]" :value="$val" :required="$f->is_required" :help="$f->help_text" :options="$opts" blank="Select…" :full="$f->type === 'textarea'" step="any"/>
      @endif
    @endforeach
    </div>
  </div>
@endforeach
