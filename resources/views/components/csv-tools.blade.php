@props(['sampleRoute', 'exportRoute', 'importRoute', 'module', 'canImport' => false, 'heading' => 'CSV tools', 'help' => 'Import creates new records only. Existing records are skipped.'])
<section class="panel panel-content" aria-label="{{ $heading }} data transfer">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div><h2 class="font-semibold">{{ $heading }}</h2><p class="help-text">{{ $help }}</p></div>
        <div class="flex flex-wrap items-center gap-2">
            <a class="ui-button button button-quiet button-sm" href="{{ route($sampleRoute) }}">Download sample CSV</a>
            <a class="ui-button button button-quiet button-sm" href="{{ route($exportRoute) }}">Export CSV</a>
            @if ($canImport)
                <form method="POST" action="{{ route($importRoute) }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2">
                    @csrf
                    <label class="sr-only" for="csv-upload-{{ str_replace('.', '-', $importRoute) }}">Choose CSV file</label>
                    <input id="csv-upload-{{ str_replace('.', '-', $importRoute) }}" type="file" name="file" accept=".csv,text/csv" required class="max-w-64 text-sm">
                    <button class="ui-button button button-primary button-sm" type="submit">Import CSV</button>
                </form>
            @endif
        </div>
    </div>
    @if ($errors->has('file'))<p class="field-error mt-2" role="alert">{{ $errors->first('file') }}</p>@endif
    @if (session('csv_summary') && session('csv_module') === $module)
        @php($summary = session('csv_summary'))
        <div class="notice notice-{{ ($summary['failed'] ?? 0) > 0 ? 'warning' : 'success' }} mt-3" role="status">
            Imported {{ $summary['imported'] ?? 0 }}, failed {{ $summary['failed'] ?? 0 }}, skipped {{ $summary['skipped'] ?? 0 }}.
            @if (!empty($summary['errors']))<ul class="mt-2 list-disc pl-5">@foreach ($summary['errors'] as $error)<li>Row {{ $error['row'] }}: {{ $error['message'] }}</li>@endforeach</ul>@endif
        </div>
    @endif
</section>
