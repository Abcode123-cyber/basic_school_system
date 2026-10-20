@extends('layouts.platform')
@section('title', 'Platform settings')
@section('content')
<x-page-header title="Platform settings" subtitle="Every setting below is read by the application. Changes are audited with before and after values."/>
<x-alert type="info">These apply to the whole platform. Schools keep their own settings (for example their guardian limit); changing a platform default never rewrites an existing school's setting.</x-alert>
<x-form form-id="platform-settings" :action="route('platform.settings.update')" method="PUT">
  <div class="card"><div class="card-body"><div class="form-grid">
    @foreach($registry as $key => $def)
      <x-field :name="$key" :label="$def['label']" :type="$def['type'] === 'int' ? 'number' : ($def['type'] === 'text' ? 'textarea' : 'text')" :value="$values[$key]" :help="$def['help'].($key === 'upload_limit_mb' ? ' (This server allows up to '.$phpLimitMb.' MB.)' : '')" :full="$def['type'] === 'text'"/>
    @endforeach
  </div><div class="form-actions"><button class="btn">Save settings</button></div></div></div>
</x-form>
@endsection
