@props(['variant' => 'secondary', 'size' => 'default', 'type' => 'button'])
<button type="{{ $type }}" {{ $attributes->class(['button', 'ui-button', 'button-primary' => $variant === 'primary', 'button-danger' => $variant === 'danger', 'button-quiet' => $variant === 'quiet', 'button-sm' => $size === 'sm']) }}>{{ $slot }}</button>
