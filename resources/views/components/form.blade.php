@props(['formId', 'action', 'method' => 'POST', 'files' => false])
{{-- A scoped form: old input and errors are only shown in the form that was actually submitted. --}}
<form method="POST" action="{{ $action }}" novalidate @if($files) enctype="multipart/form-data" @endif {{ $attributes }}>
  @csrf
  @if(strtoupper($method) !== 'POST') @method($method) @endif
  <input type="hidden" name="_form" value="{{ $formId }}">
  {{ $slot }}
</form>
