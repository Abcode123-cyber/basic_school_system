@props(['title', 'subtitle' => null, 'crumbs' => []])
<div class="page-header">
  <div>
    @if($crumbs)
      <nav class="breadcrumb" aria-label="Breadcrumb">
        @foreach($crumbs as $label => $url)
          @if($url)<a href="{{ $url }}">{{ $label }}</a><span aria-hidden="true">/</span>@else<span aria-current="page">{{ $label }}</span>@endif
        @endforeach
      </nav>
    @endif
    <h1>{{ $title }}</h1>
    @if($subtitle)<p>{{ $subtitle }}</p>@endif
  </div>
  @if(! $slot->isEmpty())<div class="row">{{ $slot }}</div>@endif
</div>
