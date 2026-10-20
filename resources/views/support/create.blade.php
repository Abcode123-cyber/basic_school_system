@extends('layouts.app')
@section('title', 'New support request')
@section('content')
<x-page-header title="New support request" :crumbs="['Help & support' => route('help.index'), 'New request' => null]"/>
<x-form form-id="ticket" :action="route('help.store')"><div class="card"><div class="card-body"><div class="form-grid">
  <x-field name="subject" label="Subject" required full/>
  <x-field name="category" label="What is it about?" type="select" :options="\App\Models\SupportTicket::CATEGORIES" value="question"/>
  <x-field name="priority" label="How urgent?" type="select" :options="['low' => 'Low', 'normal' => 'Normal', 'high' => 'High — blocking our work']" value="normal"/>
  <x-field name="description" label="Describe what you need or what went wrong" type="textarea" required full help="Do not include passwords."/>
</div><div class="form-actions"><a class="btn btn-secondary" href="{{ route('help.index') }}">Cancel</a><button class="btn">Send request</button></div></div></div></x-form>
@endsection
