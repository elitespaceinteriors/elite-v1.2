<div>
    <div class="page-header">
        <div>
            <div class="eyebrow">Administration</div>
            <h1 class="page-title">Data Management</h1>
            <p class="page-description">Import and export supported workspace records from one place. Each action uses the permissions for its data module.</p>
        </div>
    </div>

    <div class="notice" role="note">Imports add new records only. Duplicate rows are skipped, and validation summaries are shown after each upload. User imports create pending accounts without roles or permissions.</div>

    <div class="grid-2" style="margin-top:14px">
        @foreach($modules as $module)
            <section class="panel" aria-labelledby="data-module-{{ $module['key'] }}">
                <div class="panel-heading">
                    <div>
                        <h2 id="data-module-{{ $module['key'] }}">{{ $module['name'] }}</h2>
                        <p class="help-text">{{ $module['description'] }}</p>
                    </div>
                </div>
                <div class="panel-content">
                    <x-csv-tools
                        :module="$module['key']"
                        :sample-route="$module['sample']"
                        :export-route="$module['export']"
                        :import-route="$module['import']"
                        :can-import="$module['can_import']"
                        help="Download a sample template, export current records, or import a validated CSV file."
                    />
                </div>
            </section>
        @endforeach
    </div>
</div>
