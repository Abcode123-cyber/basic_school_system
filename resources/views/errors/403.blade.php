@extends('layouts.guest')
@section('title', 'Access denied')
@section('content')
<h1 style="font-size:1.3rem" class="mb-1">You can't open this</h1>
<p class="muted">{{ $exception->getMessage() ?: 'You do not have permission to view this page.' }}</p>
<p class="small"><a href="{{ url('/') }}">Back to the start</a>@if(auth()->check()) · <a href="{{ url()->previous() }}">Go back</a>@endif</p>
@endsection
