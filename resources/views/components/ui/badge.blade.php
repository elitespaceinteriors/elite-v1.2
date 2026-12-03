@props(['tone' => 'neutral'])
<span {{ $attributes->class(['badge', 'badge-success' => $tone === 'success', 'badge-warning' => $tone === 'warning', 'badge-danger' => $tone === 'danger', 'badge-info' => $tone === 'info']) }}>{{ $slot }}</span>
