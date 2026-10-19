@props(['type' => 'info', 'title' => null])
@php $icon = ['ok' => 'check-circle', 'bad' => 'alert', 'warn' => 'alert', 'info' => 'info'][$type] ?? 'info'; @endphp
<div {{ $attributes->class(['alert', 'alert-'.$type]) }} role="{{ $type === 'bad' ? 'alert' : 'status' }}">
  <x-icon :name="$icon"/>
  <div class="alert-body">@if($title)<strong>{{ $title }}</strong>@endif {{ $slot }}</div>
</div>
