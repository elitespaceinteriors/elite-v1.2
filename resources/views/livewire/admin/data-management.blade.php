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
            <x-csv-tools
                :module="$module['key']"
                :sample-route="$module['sample']"
                :export-route="$module['export']"
                :import-route="$module['import']"
                :can-import="$module['can_import']"
                :heading="$module['name']"
                :help="$module['description']"
            />
        @endforeach
    </div>
</div>
