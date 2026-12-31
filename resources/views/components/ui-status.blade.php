@props(['status', 'label' => null])
{{-- One status pill for every list. The colour supports the text; it never replaces it. --}}
@php($tone = match (strtolower((string) $status)) {
    'approved', 'publish', 'active', 'activated', 'enabled', 'healthy', 'completed', 'success', 'po_received', 'valid' => 'success',
    'submitted', 'pending', 'future', 'waiting_for_approval', 'completed_with_warnings', 'processing', 'running', 'validated', 'locked', 'warning' => 'warning',
    'returned' => 'attention',
    'rejected', 'failed', 'invalid' => 'danger',
    default => 'neutral',
})
<span {{ $attributes->class(['status-pill', "status-pill-$tone"]) }}>{{ $label ?? \Illuminate\Support\Str::ucfirst(str_replace('_', ' ', (string) $status)) }}</span>
