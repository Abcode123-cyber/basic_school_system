@extends('layouts.guest')
@section('title', 'Not found')
@section('content')
<h1 style="font-size:1.3rem" class="mb-1">Page not found</h1>
<p class="muted">The page you asked for does not exist, or you do not have access to it.</p>
<p class="small"><a href="{{ url('/') }}">Back to the start</a></p>
@endsection
