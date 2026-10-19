@if(session('status'))<x-alert type="ok">{{ session('status') }}</x-alert>@endif
@if(session('warning'))<x-alert type="warn">{{ session('warning') }}</x-alert>@endif
@if(session('error'))<x-alert type="bad">{{ session('error') }}</x-alert>@endif
@if($errors->any() && ! ($hideErrorSummary ?? false))
  <x-alert type="bad" title="Please fix the following:">
    <ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
  </x-alert>
@endif
