@props(['label' => null, 'error' => null, 'type' => 'text'])
<label class="field">@if($label)<span class="field-label">{{ $label }}</span>@endif<input type="{{ $type }}" {{ $attributes->class(['input', 'input-invalid' => $error]) }}>@if($error)<span class="field-error">{{ $error }}</span>@endif</label>
