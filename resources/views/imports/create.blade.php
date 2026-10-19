@extends('layouts.app')
@section('title', 'Import students')
@section('content')
<x-page-header title="Import students" subtitle="Upload a CSV file. You will see exactly what will happen before anything is saved." :crumbs="['Imports' => route('imports.index'), 'New import' => null]"/>
<div class="grid grid-main">
  <x-form form-id="import" :files="true" :action="route('imports.store')" class="card">
    <div class="card-body">
      <div class="steps"><span class="step on">1 · Upload</span><span class="step">2 · Review</span><span class="step">3 · Import</span></div>
      <div class="file-drop"><x-icon name="upload" size="lg"/>
        <x-field name="file" label="CSV file" type="file" required accept=".csv,text/csv,text/plain" help="Up to 2,000 rows and 2 MB. In Excel: File → Save As → CSV UTF-8."/></div>
      <div class="form-actions mt-2"><a class="btn btn-secondary" href="{{ route('imports.index') }}">Cancel</a><button class="btn" type="submit">Upload &amp; check file</button></div>
    </div>
  </x-form>
  <div class="card"><div class="card-head"><h2>Before you start</h2></div><div class="card-body small">
    <p><a class="btn btn-secondary btn-sm" href="{{ route('imports.template') }}"><x-icon name="download" size="sm"/>Download template</a></p>
    <ul style="padding-left:18px">
      <li><strong>Required:</strong> first_name, last_name.</li>
      <li><strong>Admission number</strong> may be left blank to generate one. If it already exists in this school the row is rejected — existing students are never overwritten.</li>
      <li><strong>Class, arm and session</strong> must match your Academic structure exactly. Session defaults to the current one.</li>
      <li><strong>Dates</strong> as YYYY-MM-DD or DD/MM/YYYY.</li>
      <li><strong>Guardians</strong> (optional): up to two per student using the guardian1_ and guardian2_ columns. A guardian with the same phone or email is reused, so siblings share one record.</li>
    </ul>
    <details><summary style="cursor:pointer" class="muted">All columns</summary><p class="muted" style="word-break:break-word">{{ implode(', ', $headers) }}</p></details>
  </div></div>
</div>
@endsection
