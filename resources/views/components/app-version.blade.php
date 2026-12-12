@php
    $versionFile = base_path('VERSION.txt');
    $applicationVersion = is_file($versionFile)
        ? trim((string) file_get_contents($versionFile))
        : config('app.version', 'v1.x.x');
@endphp
<span class="fixed bottom-2 right-3 z-50 rounded bg-white/90 px-2 py-1 text-[11px] text-slate-500 shadow-sm ring-1 ring-slate-200" aria-label="Application version">{{ $applicationVersion }}</span>
