@extends('layouts.app')
@section('title', 'School settings')
@section('content')
<x-page-header title="School settings" subtitle="Identity, branding and the policies that apply across this school."/>
<x-form form-id="settings" :action="route('settings.update')" method="PUT" :files="true">
  <div class="card"><div class="card-head"><h2>School profile</h2></div><div class="card-body">
    <div class="form-grid">
      <x-field name="name" label="School name" :value="$school->name" required/>
      <x-field name="short_name" label="Short name" :value="$school->short_name" help="Shown in the top bar."/>
      <x-field name="motto" label="Motto" :value="$school->motto" full/>
      <x-field name="address" label="Address" :value="$school->address" full/>
      <x-field name="city" label="City / town" :value="$school->city"/><x-field name="state" label="State" :value="$school->state"/>
      <x-field name="phone" label="Phone" :value="$school->phone"/><x-field name="email" label="Email" type="email" :value="$school->email"/>
      <x-field name="website" label="Website" type="url" :value="$school->website" placeholder="https://"/>
      <x-field name="timezone" label="Time zone" type="select" :options="array_combine(['Africa/Lagos'], ['Africa/Lagos (WAT)']) + array_combine(\DateTimeZone::listIdentifiers(), \DateTimeZone::listIdentifiers())" :value="$school->timezone" required/>
    </div></div></div>
  <div class="card"><div class="card-head"><h2>Branding</h2></div><div class="card-body">
    <div class="form-grid">
      <div class="field"><label for="f-settings-primary_color">Brand colour<span class="req" aria-hidden="true">*</span></label>
        <input class="input" style="height:44px;padding:4px" type="color" id="f-settings-primary_color" name="primary_color" value="{{ old('_form') === 'settings' ? old('primary_color', $school->primary_color) : $school->primary_color }}">
        <div class="field-help">Used for buttons, links and highlights across this school's workspace.</div>
        @if(old('_form') === 'settings' && $errors->has('primary_color'))<div class="field-error">{{ $errors->first('primary_color') }}</div>@endif</div>
      <div>
        <x-field name="logo" label="Logo" type="file" accept="image/png,image/jpeg,image/webp" help="PNG, JPG or WebP up to 1 MB. Square images look best."/>
        @if($school->logo_path)<div class="row small muted"><img src="{{ route('settings.logo') }}" alt="Current logo" style="width:44px;height:44px;border-radius:8px;object-fit:cover"> Current logo</div>@endif
      </div>
    </div></div></div>
  <div class="card"><div class="card-head"><h2>Guardian policy</h2></div><div class="card-body">
    @php $mode = old('_form') === 'settings' ? old('guardian_limit_mode') : ($limit === null ? 'unlimited' : 'limited'); @endphp
    <div class="form-grid">
      <x-field name="guardian_limit_mode" label="Active guardians per student" type="select" :options="['limited' => 'Limit to a maximum', 'unlimited' => 'Unlimited']" :value="$mode" fid="gl-mode"/>
      <div data-show-when="#gl-mode=limited"><x-field name="guardian_limit" label="Maximum active guardians" type="number" min="1" max="20" :value="$limit ?? 4" help="Default is 4. Staff with the right permission can still make a documented exception."/></div>
    </div></div></div>
  <div class="form-actions"><button class="btn" type="submit">Save settings</button></div>
</x-form>
@endsection
