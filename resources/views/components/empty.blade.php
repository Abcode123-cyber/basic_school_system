@props(['icon' => 'search', 'title', 'text' => null])
<div class="empty">
  <x-icon :name="$icon" size="lg"/>
  <h3>{{ $title }}</h3>
  @if($text)<p>{{ $text }}</p>@endif
  {{ $slot }}
</div>
