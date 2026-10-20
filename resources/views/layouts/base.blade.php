<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <title>@yield('title', 'Welcome') · {{ isset($school) && ! isset($platformUser) ? $school->name : ($platformName ?? config('app.name')) }}</title>
  <link rel="stylesheet" href="{{ asset('assets/app.css') }}?v={{ @filemtime(public_path('assets/app.css')) }}">
  @if(isset($school) && ! isset($platformUser) && preg_match('/^#[0-9a-fA-F]{6}$/', $school->primary_color ?? ''))
    <style>:root { --brand: {{ $school->primary_color }}; }</style>
  @endif
  @yield('head')
</head>
<body>
  @include('partials.icons')
  @yield('body')
  @include('partials.confirm-dialog')
  <script src="{{ asset('assets/app.js') }}?v={{ @filemtime(public_path('assets/app.js')) }}" defer></script>
</body>
</html>
