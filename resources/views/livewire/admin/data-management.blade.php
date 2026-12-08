<div class="transfer-page">
    @php($stepLabels = $mode === 'import' ? ['Choose Data & File', 'Map Fields', 'Configure Rules', 'Validate & Run'] : ['Choose Data & Format', 'Select Fields', 'Review & Configure', 'Preview & Export'])
    @php($stepSubtitles = $mode === 'import' ? ['Select a module and upload your CSV', 'Match source columns to fields', 'Review add-only import behavior', 'Check rows before saving'] : ['Select records and scope', 'Choose columns and order', 'Confirm filters and file name', 'Preview records and generate CSV'])
    @php($moduleFields = $module['fields'])

    <section class="transfer-page-heading">
        <div class="transfer-heading-copy">
            <div class="eyebrow">Administration / Data Management</div>
            <h1 class="page-title">Import &amp; Export Wizard</h1>
            <p class="page-description">Transfer workspace records with guided field mapping, a server-side dry run, and a permission-scoped audit trail.</p>
        </div>
        <div class="transfer-mode-switch" role="tablist" aria-label="Transfer mode">
            <button type="button" role="tab" aria-selected="{{ $mode === 'import' ? 'true' : 'false' }}" class="ui-button transfer-mode-tab {{ $mode === 'import' ? 'is-active' : '' }}" wire:click="changeMode('import')" wire:confirm="Switching transfer mode clears the current wizard. Continue?">
                <span aria-hidden="true">↑</span> Import Data
            </button>
            <button type="button" role="tab" aria-selected="{{ $mode === 'export' ? 'true' : 'false' }}" class="ui-button transfer-mode-tab {{ $mode === 'export' ? 'is-active' : '' }}" wire:click="changeMode('export')" wire:confirm="Switching transfer mode clears the current wizard. Continue?">
                <span aria-hidden="true">↓</span> Export Data
            </button>
        </div>
    </section>

    @if($notice)<div class="notice {{ $noticeTone === 'warning' ? 'notice-warning' : ($noticeTone === 'success' ? 'notice-success' : '') }} transfer-notice" role="status">{{ $notice }}</div>@endif
    @if(!$migrationReady)
        <section class="transfer-card transfer-migration" aria-labelledby="transfer-migration-title">
            <div class="transfer-inline-icon" aria-hidden="true">↻</div>
            <div><h2 id="transfer-migration-title">Transfer history setup required</h2><p>Apply the additive data-transfer history migration before running an import or export. Existing workspace records are not changed by this migration.</p></div>
            @can('administration.system.manage')<button type="button" class="ui-button button button-primary" wire:click="applyPendingMigrations" wire:loading.attr="disabled" wire:confirm="Apply pending application migrations to the configured database?">Apply pending migration</button>@else<span class="help-text">Ask an administrator with system-management permission to complete setup.</span>@endcan
            @error('migration')<p class="field-error" role="alert">{{ $message }}</p>@enderror
        </section>
    @endif

    <nav class="transfer-stepper" aria-label="Wizard progress">
        <ol>
            @foreach($stepLabels as $index => $label)
                @php($stepNumber = $index + 1)
                @php($stepState = $stepNumber < $step ? 'is-complete' : ($stepNumber === $step ? 'is-current' : 'is-upcoming'))
                <li class="transfer-step {{ $stepState }}" aria-current="{{ $stepNumber === $step ? 'step' : 'false' }}">
                    <span class="transfer-step-number">@if($stepNumber < $step)<span aria-hidden="true">✓</span>@else{{ $stepNumber }}@endif</span>
                    <span class="transfer-step-copy"><strong>{{ $label }}</strong><small>@if($stepNumber < $step)Complete @elseif($stepNumber === $step)Current step @else{{ $stepSubtitles[$index] }}@endif</small></span>
                </li>
            @endforeach
        </ol>
    </nav>

    <section class="transfer-card transfer-workspace" aria-labelledby="transfer-step-title">
        <div class="transfer-workspace-heading">
            <div>
                <div class="eyebrow">Step {{ $step }} of 4</div>
                <h2 id="transfer-step-title">
                    @if($mode === 'import')
                        @switch($step)
                            @case(1) Choose data &amp; file @break
                            @case(2) Map spreadsheet fields @break
                            @case(3) Configure import rules @break
                            @default Validate &amp; run import
                        @endswitch
                    @else
                        @switch($step)
                            @case(1) Choose data &amp; format @break
                            @case(2) Select export fields @break
                            @case(3) Review &amp; configure @break
                            @default Preview &amp; export
                        @endswitch
                    @endif
                </h2>
                <p class="help-text">{{ $mode === 'import' ? $module['description'] : 'Choose a supported dataset and export only fields visible to your account.' }}</p>
            </div>
            <span class="transfer-selected-pill"><span aria-hidden="true">✓</span>{{ $module['name'] }} selected</span>
        </div>

        @if($mode === 'import' && $step === 1)
            <section class="transfer-section" aria-labelledby="module-picker-title">
                <div class="transfer-section-title"><div><h3 id="module-picker-title">Choose a data module</h3><p>Select the records that this CSV should add. Existing matching records are skipped.</p></div></div>
                <div class="transfer-module-grid">
                    @foreach($visibleModules as $key => $option)
                        @php($isSelected = $moduleKey === $key)
                        @php($fieldKeys = $option['importFields'])
                        <button type="button" wire:key="import-module-{{ $key }}" wire:click="selectModule('{{ $key }}')" class="ui-button transfer-module-card {{ $isSelected ? 'is-selected' : '' }}" aria-pressed="{{ $isSelected ? 'true' : 'false' }}">
                            <div class="transfer-module-top"><span class="transfer-module-icon"><x-data-module-icon :name="$option['icon']" /></span><span class="transfer-module-count">{{ number_format($option['count']) }} records</span></div>
                            <span class="transfer-module-name">{{ $option['name'] }}</span>
                            <span class="transfer-module-description">{{ $option['description'] }}</span>
                            <span class="transfer-module-fields"><span>Supported fields</span><strong>{{ collect($fieldKeys)->join(', ') }}</strong></span>
                            <span class="transfer-radio" aria-hidden="true">{{ $isSelected ? '●' : '○' }}</span>
                        </button>
                    @endforeach
                </div>
            </section>

            <section class="transfer-section" aria-labelledby="upload-title">
                <div class="transfer-section-title transfer-section-title-row">
                    <div><h3 id="upload-title">Upload a source file</h3><p>CSV, XLS, XLSX, or XLSB · maximum 10 MB · up to 5,000 rows and 80 columns. Excel files are converted in your browser; the first worksheet is used, with the first row as headers by default.</p></div>
                    @if($module['sample'])<a class="ui-button button button-secondary" href="{{ route($module['sample']) }}"><span aria-hidden="true">↓</span> Download sample template</a>@endif
                </div>

                <div class="transfer-dropzone" x-data="dataTransferUpload($wire)" x-on:dragover.prevent="dragging = true" x-on:dragleave.prevent="dragging = false" x-on:drop.prevent="dragging = false; if ($event.dataTransfer.files.length) { $refs.csv.files = $event.dataTransfer.files; $refs.csv.dispatchEvent(new Event('change', { bubbles: true })); }" :class="dragging ? 'is-dragging' : ''">
                    <input x-ref="csv" class="sr-only" id="wizard-csv-file" type="file" accept=".csv,.xls,.xlsx,.xlsb,text/csv,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel.sheet.binary.macroEnabled.12" x-on:change="handleFile($event)" aria-label="Choose CSV, XLS, XLSX, or XLSB file">
                    @if(!$upload)
                        <span class="transfer-upload-icon" aria-hidden="true">↑</span>
                        <strong>Drag and drop your {{ $module['name'] }} file here</strong>
                        <span class="help-text">Use a header row. Choose its row number below if the file has a title or notes above it.</span>
                        <button type="button" class="ui-button button button-primary" x-on:click="$refs.csv.click()">Browse computer</button>
                    @else
                        <div class="transfer-file-ready">
                            <span class="transfer-file-icon" aria-hidden="true">▤</span>
                            <div><strong class="transfer-file-name">{{ $sourceFileName ?: $upload->getClientOriginalName() }}</strong><span>{{ number_format(($sourceFileSize ?: $upload->getSize()) / 1024, 1) }} KB · {{ number_format($fileRowCount) }} non-empty data rows detected</span></div>
                            <span class="transfer-status transfer-status-complete">Ready to map</span>
                            <button type="button" class="ui-button button button-quiet button-sm" wire:click="removeUpload">Remove file</button>
                            <button type="button" class="ui-button button button-secondary button-sm" x-on:click="$refs.csv.click()">Replace</button>
                        </div>
                    @endif
                    <div x-show="loading" class="transfer-loading" role="status" x-text="progress > 0 ? `Preparing and uploading file… ${progress}%` : 'Reading spreadsheet…'"></div>
                    <p x-show="error" x-text="error" class="field-error" role="alert"></p>
                </div>
                @error('upload')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                @error('headerRow')<p class="field-error" role="alert">{{ $message }}</p>@enderror

                @if($upload && $sourceHeaders)
                    <div class="transfer-header-row-control">
                        <label class="field"><span class="field-label">Header row</span><input class="input" type="number" min="1" max="20" wire:model.blur="headerRow"></label>
                        <span class="help-text">Required columns: @foreach($importFields as $field)<span class="transfer-field-chip {{ $field['required'] ? 'is-required' : '' }}">{{ $field['key'] }}{{ $field['required'] ? ' *' : '' }}</span>@endforeach</span>
                    </div>
                @endif
            </section>
        @endif

        @if($mode === 'import' && $step === 2)
            <section class="transfer-section">
                <div class="transfer-section-title transfer-section-title-row">
                    <div><h3>Match source columns to supported fields</h3><p>Automatic matches are suggestions. You can change any destination or ignore a column.</p></div>
                    <button type="button" class="ui-button button button-secondary" wire:click="autoMatch">Auto-match fields</button>
                </div>
                <div class="transfer-header-offset"><label class="field"><span class="field-label">Header row</span><input class="input" type="number" min="1" max="20" wire:model.blur="headerRow"></label><span class="help-text">File: <strong>{{ $sourceFileName ?: $upload?->getClientOriginalName() }}</strong> · {{ number_format($fileRowCount) }} data rows</span></div>
                @error('mapping')<div class="notice notice-warning" role="alert">{{ $message }}</div>@enderror
                <div class="transfer-table-wrap">
                    <table class="transfer-table">
                        <thead><tr><th scope="col">Source column</th><th scope="col">Sample value</th><th scope="col">Mapping status</th><th scope="col">Destination field</th><th scope="col">Requirement</th></tr></thead>
                        <tbody>
                            @foreach($sourceHeaders as $index => $header)
                                @php($destination = $mapping[(string) $index] ?? 'skip')
                                @php($duplicateDestination = $destination !== 'skip' && count(array_filter($mapping, fn ($value) => $value === $destination)) > 1)
                                @php($destinationField = collect($importFields)->firstWhere('key', $destination))
                                <tr wire:key="mapping-{{ $index }}" class="{{ $duplicateDestination ? 'is-row-warning' : '' }}">
                                    <td><strong>{{ $header }}</strong></td><td class="transfer-sample-value">{{ $sampleValues[$index] ?? '—' }}</td>
                                    <td><span class="transfer-status {{ $destination === 'skip' ? 'transfer-status-warning' : ($duplicateDestination ? 'transfer-status-warning' : 'transfer-status-complete') }}">{{ $destination === 'skip' ? 'Unmapped' : ($duplicateDestination ? 'Duplicate target' : 'Matched') }}</span></td>
                                    <td><select class="select transfer-destination" aria-label="Map {{ $header }}" wire:change="mapColumn({{ $index }}, $event.target.value)"><option value="skip" @selected($destination === 'skip')>Ignore this column</option>@foreach($importFields as $field)<option value="{{ $field['key'] }}" @selected($destination === $field['key'])>{{ $field['label'] }} ({{ $field['key'] }})</option>@endforeach</select></td>
                                    <td>@if($destinationField)<span class="{{ $destinationField['required'] ? 'transfer-required' : 'help-text' }}">{{ $destinationField['required'] ? 'Required' : 'Optional' }}</span>@else<span class="help-text">Ignored</span>@endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @php($mappedCount = count(array_filter($mapping, fn ($value) => $value !== 'skip')))
                <div class="transfer-mapping-summary"><span>{{ $mappedCount }} of {{ count($sourceHeaders) }} source columns mapped</span><span>Required: @foreach($importFields as $field)@if($field['required']){{ $field['key'] }}@if(!$loop->last), @endif @endif @endforeach</span></div>
            </section>
        @endif

        @if($mode === 'import' && $step === 3)
            <section class="transfer-section">
                <div class="transfer-section-title"><h3>Import behavior</h3><p>Rules are fixed to preserve existing workspace controls. The import will not overwrite records or bypass reviews.</p></div>
                <div class="transfer-rules-grid">
                    <article class="transfer-rule"><span class="transfer-rule-mark">✓</span><div><strong>Handle matching records safely</strong><p>Repeated rows in the file are skipped. Matching MBOQ item codes can update non-empty mapped fields when you have item update permission; other modules keep their existing skip behavior.</p></div></article>
                    <article class="transfer-rule"><span class="transfer-rule-mark">✓</span><div><strong>Ignore unmapped columns</strong><p>Only fields mapped in Step 2 reach the importer. Other spreadsheet columns are discarded.</p></div></article>
                    <article class="transfer-rule"><span class="transfer-rule-mark">✓</span><div><strong>Treat blank cells as empty</strong><p>Blank cells become null and follow the existing module validation rules.</p></div></article>
                    @if($moduleKey === 'mboq_items')<article class="transfer-rule"><span class="transfer-rule-mark">✓</span><div><strong>Rate review remains required</strong><p>Permitted proposed rates are saved as pending rate-history entries. Approved rates are never changed directly by an import.</p></div></article>@endif
                    @if($moduleKey === 'users')<article class="transfer-rule"><span class="transfer-rule-mark">✓</span><div><strong>New users remain pending</strong><p>The CSV cannot set passwords, Entra identities, roles, or permissions.</p></div></article>@endif
                    @if($moduleKey === 'clients')<article class="transfer-rule"><span class="transfer-rule-mark">✓</span><div><strong>Match client records safely</strong><p>Existing GSTIN values are skipped. Contact data must be a valid JSON array in the contacts_json field.</p></div></article>@endif
                    @if(in_array($moduleKey, ['catalog_categories','catalog_units'], true))<article class="transfer-rule"><span class="transfer-rule-mark">✓</span><div><strong>Reference values stay consistent</strong><p>Imported category slugs and billing unit codes are validated against their current relationships.</p></div></article>@endif
                </div>
                <div class="transfer-policy-note"><strong>Dry-run first.</strong> Continuing to the next step validates the full CSV against the current database without creating or changing records.</div>
            </section>
        @endif

        @if($mode === 'import' && $step === 4)
            @if(isset($validationResult['import_result']))
                @php($result = $validationResult['import_result'])
                <section class="transfer-completion" aria-live="polite">
                    <span class="transfer-completion-icon" aria-hidden="true">{{ $result['failed'] ? '!' : '✓' }}</span>
                    <div><h3>{{ $result['failed'] ? 'Import completed with issues' : 'Import complete' }}</h3><p>{{ $upload?->getClientOriginalName() }} · {{ number_format($result['added'] ?? $result['successful']) }} added · {{ number_format($result['updated'] ?? 0) }} updated · {{ number_format($result['skipped']) }} skipped · {{ number_format($result['failed']) }} failed</p></div>
                    <span class="transfer-status {{ $result['failed'] || $result['skipped'] ? 'transfer-status-warning' : 'transfer-status-complete' }}">{{ str_replace('_', ' ', ucfirst($result['status'])) }}</span>
                </section>
                @if($currentRunId)<div class="transfer-report-actions"><button type="button" class="ui-button button button-secondary" wire:click="downloadHistoryReport({{ $currentRunId }})">Download import report</button><button type="button" class="ui-button button button-primary" wire:click="startAnother">Start another import</button><a class="ui-button button button-quiet" href="{{ route('admin.data-management') }}">Return to Data Management</a></div>@endif
            @else
                @php($summary = $validationResult)
                <section class="transfer-section">
                    <div class="transfer-section-title transfer-section-title-row"><div><h3>Dry-run validation results</h3><p>{{ $upload?->getClientOriginalName() }} · no database records have been modified.</p></div><button type="button" class="ui-button button button-secondary" wire:click="downloadValidationReport">Download validation error report</button></div>
                    <div class="transfer-stat-grid">
                        <article><span>Total rows</span><strong>{{ number_format($summary['total'] ?? 0) }}</strong></article>
                        <article class="is-success"><span>Valid</span><strong>{{ number_format($summary['valid'] ?? 0) }}</strong></article>
                        <article class="is-info"><span>Warnings</span><strong>{{ number_format($summary['warnings'] ?? 0) }}</strong></article>
                        <article class="is-danger"><span>Invalid</span><strong>{{ number_format($summary['invalid'] ?? 0) }}</strong></article>
                    <article class="is-warning"><span>Duplicates</span><strong>{{ number_format($summary['duplicates'] ?? 0) }}</strong></article>
                    @if($moduleKey === 'mboq_items')<article class="is-info"><span>Existing items to update</span><strong>{{ number_format($summary['updates'] ?? 0) }}</strong></article>@endif
                        <article><span>Eligible to import</span><strong>{{ number_format($summary['eligible'] ?? 0) }}</strong></article>
                    </div>
                    <div class="transfer-preview-toolbar">
                        <label class="field"><span class="field-label">Search preview</span><input class="input" type="search" wire:model.live.debounce.400ms="previewSearch" placeholder="Search mapped values"></label>
                        <label class="field"><span class="field-label">Filter rows</span><select class="select" wire:model.live="previewFilter"><option value="all">All statuses</option><option value="valid">Valid</option>@if($moduleKey === 'mboq_items')<option value="update">Existing items to update</option>@endif<option value="warning">Warnings</option><option value="duplicate">Duplicates</option><option value="invalid">Invalid</option></select></label>
                        <span class="help-text">Showing up to {{ count($filteredPreview) }} of {{ number_format($summary['total'] ?? 0) }} rows in this preview.</span>
                    </div>
                    <div class="transfer-table-wrap transfer-preview-wrap">
                        <table class="transfer-table"><thead><tr><th scope="col">Row</th>@foreach($importFields as $field)<th scope="col">{{ $field['key'] }}</th>@endforeach<th scope="col">Validation</th><th scope="col">Details</th></tr></thead><tbody>
                            @forelse($filteredPreview as $row)
                                <tr wire:key="preview-row-{{ $row['number'] }}"><td>{{ $row['number'] }}</td>@foreach($importFields as $field)<td>{{ $row['data'][$field['key']] ?? '—' }}</td>@endforeach<td><span class="transfer-status transfer-status-{{ in_array($row['status'], ['valid', 'update'], true) ? 'complete' : ($row['status'] === 'invalid' || $row['status'] === 'duplicate' ? 'danger' : 'warning') }}">{{ $row['status'] === 'update' ? 'Update' : ucfirst($row['status']) }}</span></td><td>{{ implode(' ', $row['errors']) ?: ($row['status'] === 'update' ? 'Matching item fields will be updated; proposed rates remain pending review.' : ($row['status'] === 'duplicate' ? 'This row repeats an item in the same file or matches a record you cannot update.' : ($row['status'] === 'warning' ? 'Unmapped source values will be ignored.' : '—'))) }}</td></tr>
                            @empty<tr><td colspan="{{ count($importFields) + 3 }}" class="empty-state">No rows match this filter.</td></tr>@endforelse
                        </tbody></table>
                    </div>
                    @error('import')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                    <div class="transfer-export-confirm">
                        <div><strong>{{ number_format($summary['eligible'] ?? 0) }} records are eligible</strong><p>New items are added. Existing MBOQ items update from non-empty mapped values; rate changes are recorded as pending review proposals. Repeated rows in the same file are skipped.</p></div>
                        <button type="button" class="ui-button button button-primary" wire:click="importValidated" wire:loading.attr="disabled" @disabled(($summary['eligible'] ?? 0) === 0) wire:confirm="Apply the validated additions and permitted MBOQ updates now? Rate changes remain pending review.">
                            <span wire:loading.remove wire:target="importValidated">Confirm import</span><span wire:loading wire:target="importValidated">Importing records…</span>
                        </button>
                    </div>
                </section>
            @endif
        @endif

        @if($mode === 'export' && $step === 1)
            <section class="transfer-section">
                <div class="transfer-section-title"><div><h3>Choose a data module</h3><p>Counts are live database counts scoped to records your account may access.</p></div><span class="transfer-format-pill">CSV export</span></div>
                <div class="transfer-module-grid">
                    @foreach($visibleModules as $key => $option)
                        @php($isSelected = $moduleKey === $key)
                        <button type="button" wire:key="export-module-{{ $key }}" wire:click="selectModule('{{ $key }}')" class="ui-button transfer-module-card {{ $isSelected ? 'is-selected' : '' }}" aria-pressed="{{ $isSelected ? 'true' : 'false' }}">
                            <div class="transfer-module-top"><span class="transfer-module-icon"><x-data-module-icon :name="$option['icon']" /></span><span class="transfer-module-count">{{ number_format($option['count']) }} records</span></div>
                            <span class="transfer-module-name">{{ $option['name'] }}</span><span class="transfer-module-description">{{ $option['description'] }}</span>
                            <span class="transfer-module-fields"><span>Available export fields</span><strong>{{ collect(array_keys($option['fields']))->take(4)->join(', ') }}</strong></span>
                            <span class="transfer-radio" aria-hidden="true">{{ $isSelected ? '●' : '○' }}</span>
                        </button>
                    @endforeach
                </div>
                <div class="transfer-export-options">
                    <div class="transfer-format-card"><span class="transfer-module-icon"><x-data-module-icon name="receipt_long" /></span><div><strong>CSV format</strong><p>UTF-8 with a byte-order mark. Spreadsheet-formula-leading values are safely escaped.</p></div><span class="transfer-format-pill">Available</span></div>
                    @if(in_array($moduleKey, ['mboq_items','catalog_categories','catalog_units','clients'], true))
                        <label class="field"><span class="field-label">Record scope</span><select class="select" wire:model.live="recordScope"><option value="all">All records</option><option value="active">Active records</option>@if(in_array($moduleKey, ['mboq_items','clients'], true))<option value="inactive">Inactive records</option>@endif @if($moduleKey === 'mboq_items')<option value="archived">Archived items</option>@endif</select></label>
                    @endif
                    @if($moduleKey === 'users')<label class="field"><span class="field-label">Account status</span><select class="select" wire:model.live="recordStatus"><option value="all">All statuses</option><option value="active">Active</option><option value="pending">Pending</option><option value="disabled">Disabled</option></select></label>@endif
                    @if($moduleKey === 'saved_quotations')<label class="field"><span class="field-label">Review status</span><select class="select" wire:model.live="recordStatus"><option value="all">All statuses</option><option value="submitted">Submitted</option><option value="approved">Approved</option><option value="returned">Returned</option></select></label>@endif
                    @if($moduleKey === 'purchase_orders')<label class="field"><span class="field-label">Received date from</span><input type="date" class="input" wire:model.live="dateFrom"></label><label class="field"><span class="field-label">Received date to</span><input type="date" class="input" wire:model.live="dateTo"></label>@endif
                </div>
            </section>
        @endif

        @if($mode === 'export' && $step === 2)
            <section class="transfer-section">
                <div class="transfer-section-title transfer-section-title-row"><div><h3>Select the fields to export</h3><p>Identifier fields stay selected so rows can be traced back to the workspace.</p></div><div class="transfer-actions"><button type="button" class="ui-button button button-quiet button-sm" wire:click="selectAllFields">Select all</button><button type="button" class="ui-button button button-quiet button-sm" wire:click="deselectOptionalFields">Deselect optional</button><button type="button" class="ui-button button button-secondary button-sm" wire:click="restoreDefaultFields">Restore defaults</button></div></div>
                <div class="transfer-field-list">
                    @foreach($exportFields as $fieldKey)
                        @php($field = $moduleFields[$fieldKey])
                        @php($isRequired = in_array($fieldKey, $requiredExportFields, true))
                        <div class="transfer-field-option" wire:key="export-field-{{ $fieldKey }}">
                            <input id="export-field-{{ $fieldKey }}" type="checkbox" value="{{ $fieldKey }}" wire:model.live="selectedFields" @disabled($isRequired)>
                            <label for="export-field-{{ $fieldKey }}"><strong>{{ $field['label'] }}</strong><small>{{ $fieldKey }}{{ $isRequired ? ' · identifier' : '' }}</small></label>
                            @if(in_array($fieldKey, $selectedFields, true))<span class="transfer-field-order"><button type="button" aria-label="Move {{ $field['label'] }} up" wire:click.prevent="reorderField('{{ $fieldKey }}','up')" class="ui-button">↑</button><button type="button" aria-label="Move {{ $field['label'] }} down" wire:click.prevent="reorderField('{{ $fieldKey }}','down')" class="ui-button">↓</button></span>@endif
                        </div>
                    @endforeach
                </div>
                @error('selectedFields')<p class="field-error" role="alert">{{ $message }}</p>@enderror
            </section>
        @endif

        @if($mode === 'export' && $step === 3)
            <section class="transfer-section">
                <div class="transfer-section-title"><h3>Review export settings</h3><p>Review the data scope, fields and output name before previewing records.</p></div>
                <div class="transfer-review-grid">
                    <article><span>Module</span><strong>{{ $module['name'] }}</strong></article><article><span>Format</span><strong>CSV (UTF-8)</strong></article>
                    <article><span>Estimated records</span><strong>{{ number_format($exportCount) }}</strong></article>
                    <article><span>Scope</span><strong>@if($moduleKey === 'users'){{ ucfirst($recordStatus) }} accounts @elseif(in_array($moduleKey, ['saved_quotations'], true)){{ ucfirst($recordStatus) }} review status @elseif($moduleKey === 'purchase_orders'){{ $dateFrom ?: 'Any date' }} → {{ $dateTo ?: 'Any date' }} @else{{ ucfirst($recordScope) }} records @endif</strong></article>
                </div>
                <div class="transfer-selected-fields"><strong>Selected fields ({{ count($selectedFields) }})</strong><div>@foreach($selectedFields as $field)<span class="transfer-field-chip">{{ $moduleFields[$field]['label'] ?? $field }}</span>@endforeach</div></div>
                <label class="field transfer-filename"><span class="field-label">File name</span><input class="input" type="text" maxlength="120" wire:model="exportFileName">@error('exportFileName')<span class="field-error">{{ $message }}</span>@enderror</label>
                @error('dateTo')<p class="field-error" role="alert">{{ $message }}</p>@enderror
            </section>
        @endif

        @if($mode === 'export' && $step === 4)
            @if($currentRunId && $selectedHistoryId === $currentRunId)
                @php($completedExport = \App\Models\DataTransferRun::query()->find($currentRunId))
                <section class="transfer-completion" aria-live="polite"><span class="transfer-completion-icon" aria-hidden="true">✓</span><div><h3>Export complete</h3><p>{{ number_format($completedExport?->successful_records ?? 0) }} rows · {{ $completedExport?->file_name }}</p></div><span class="transfer-status transfer-status-complete">Completed</span></section>
                <div class="transfer-report-actions"><button type="button" class="ui-button button button-primary" wire:click="downloadExport({{ $currentRunId }})">Download CSV</button><button type="button" class="ui-button button button-secondary" wire:click="startAnother">Start another export</button><a class="ui-button button button-quiet" href="{{ route('admin.data-management') }}">Return to Data Management</a></div>
            @else
                <section class="transfer-section">
                    <div class="transfer-section-title"><div><h3>Preview filtered records</h3><p>Previewing {{ min(5, $validationResult['export_count'] ?? 0) }} of {{ number_format($validationResult['export_count'] ?? 0) }} matching records.</p></div><span class="transfer-format-pill">CSV export</span></div>
                    <div class="transfer-table-wrap transfer-preview-wrap"><table class="transfer-table"><thead><tr>@foreach($selectedFields as $field)<th scope="col">{{ $moduleFields[$field]['label'] ?? $field }}</th>@endforeach</tr></thead><tbody>@forelse($validationResult['export_preview'] ?? [] as $row)<tr wire:key="export-preview-{{ $loop->index }}">@foreach($selectedFields as $field)<td>{{ $row[$field] ?? '—' }}</td>@endforeach</tr>@empty<tr><td colspan="{{ max(count($selectedFields), 1) }}" class="empty-state">No records match these filters. A header-only CSV can still be exported.</td></tr>@endforelse</tbody></table></div>
                    <div class="transfer-export-confirm"><div><strong>Ready to create {{ $exportFileName }}</strong><p>The export contains only selected fields and records you are authorized to view.</p></div><button type="button" class="ui-button button button-primary" wire:click="exportData" wire:loading.attr="disabled"><span wire:loading.remove wire:target="exportData">Generate export</span><span wire:loading wire:target="exportData">Creating secure CSV…</span></button></div>
                    @error('export')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                </section>
            @endif
        @endif

        <footer class="transfer-workspace-footer">
            <span class="transfer-safe-note"><span aria-hidden="true">✓</span>@if($mode === 'import')Dry-run validation happens before any workspace records are written. @else Exports are generated from permission-scoped queries and stored in private application storage. @endif</span>
            <div class="transfer-actions">
                @if($step > 1 && !isset($validationResult['import_result']) && !($mode === 'export' && $currentRunId && $selectedHistoryId === $currentRunId))<button type="button" class="ui-button button button-secondary" wire:click="backStep">Back</button>@endif
                @if(!isset($validationResult['import_result']) && !($mode === 'export' && $currentRunId && $selectedHistoryId === $currentRunId))
                    <button type="button" class="ui-button button button-quiet" wire:click="cancelWizard" wire:confirm="Discard the current transfer and its uploaded file?">Cancel</button>
                    @if($step < 4)<button type="button" class="ui-button button button-primary" wire:click="continueStep" wire:loading.attr="disabled" wire:target="continueStep,upload"><span wire:loading.remove wire:target="continueStep">{{ $step === 3 && $mode === 'import' ? 'Validate all rows' : 'Continue' }}</span><span wire:loading wire:target="continueStep">{{ $mode === 'import' && $step === 3 ? 'Validating rows…' : 'Loading…' }}</span><span aria-hidden="true">→</span></button>@endif
                @endif
            </div>
        </footer>
    </section>

    <section class="transfer-history" aria-labelledby="transfer-history-title">
        <div class="transfer-history-heading"><div><h2 id="transfer-history-title">Recent Transfers</h2><p>Completed and failed transfers are recorded here with their actor, counts and results.</p></div><a class="transfer-history-link" href="#transfer-history-title">View all transfers · {{ number_format($history instanceof \Illuminate\Pagination\LengthAwarePaginator ? $history->total() : 0) }}</a></div>
        <div class="transfer-history-filters">
            <label class="field"><span class="field-label">Search file name</span><input class="input" type="search" wire:model.live.debounce.350ms="historySearch" wire:change="updateHistoryFilters" placeholder="Search transfers"></label>
            <label class="field"><span class="field-label">Direction</span><select class="select" wire:model.live="historyDirection" wire:change="updateHistoryFilters"><option value="all">All directions</option><option value="import">Import</option><option value="export">Export</option></select></label>
            <label class="field"><span class="field-label">Module</span><select class="select" wire:model.live="historyModule" wire:change="updateHistoryFilters"><option value="all">All modules</option>@foreach($modules as $key => $option)<option value="{{ $key }}">{{ $option['name'] }}</option>@endforeach</select></label>
        </div>
        @if($migrationReady)
            <div class="transfer-table-wrap"><table class="transfer-table transfer-history-table"><thead><tr><th>File name</th><th>Direction</th><th>Module</th><th class="text-right">Total</th><th class="text-right">Succeeded</th><th>Skipped / failed</th><th>Status</th><th>Performed by</th><th>Date &amp; time</th><th>Actions</th></tr></thead><tbody>
                @forelse($history as $run)
                    @php($statusTone = $run->status === 'completed' ? 'complete' : (in_array($run->status, ['completed_with_warnings','processing','validated'], true) ? 'warning' : 'danger'))
                    <tr wire:key="transfer-run-{{ $run->id }}"><td class="transfer-filename-cell">{{ $run->file_name }}</td><td>{{ ucfirst($run->direction) }}</td><td>{{ $modules[$run->module_key]['name'] ?? $run->module_key }}</td><td class="text-right">{{ number_format($run->total_records) }}</td><td class="text-right">{{ number_format($run->successful_records) }}</td><td>{{ number_format($run->skipped_records) }} skipped · {{ number_format($run->failed_records) }} failed</td><td><span class="transfer-status transfer-status-{{ $statusTone }}">{{ str_replace('_', ' ', ucfirst($run->status)) }}</span></td><td>{{ $run->performer?->name ?? '—' }}</td><td>{{ $run->created_at?->timezone(config('app.timezone'))->format('d M Y, h:i A') }}</td><td><div class="transfer-row-actions"><button type="button" class="ui-button button button-quiet button-sm" wire:click="viewTransfer({{ $run->id }})">Details</button>@if($run->direction === 'export')<button type="button" class="ui-button button button-quiet button-sm" wire:click="downloadExport({{ $run->id }})">Download</button>@elseif(($run->report['errors'] ?? []) !== [])<button type="button" class="ui-button button button-quiet button-sm" wire:click="downloadHistoryReport({{ $run->id }})">Report</button>@endif</div></td></tr>
                @empty<tr><td colspan="10" class="empty-state">No transfers have been recorded yet. Completed and failed imports and exports will appear here.</td></tr>@endforelse
            </tbody></table></div>
            @if($history instanceof \Illuminate\Pagination\LengthAwarePaginator && $history->hasPages())<div class="transfer-pagination">{{ $history->links() }}</div>@endif
        @else
            <div class="empty-state">Transfer history will appear here after the additive history migration is applied.</div>
        @endif
    </section>

    @if($selectedRun)
        <div class="transfer-modal-backdrop" wire:click.self="closeTransferDetails">
            <section class="transfer-modal" role="dialog" aria-modal="true" aria-labelledby="transfer-detail-title">
                <header><div><div class="eyebrow">Transfer detail</div><h2 id="transfer-detail-title">{{ $selectedRun->file_name }}</h2></div><button type="button" class="ui-button transfer-modal-close" wire:click="closeTransferDetails" aria-label="Close transfer details">×</button></header>
                <dl><div><dt>Direction</dt><dd>{{ ucfirst($selectedRun->direction) }}</dd></div><div><dt>Module</dt><dd>{{ $modules[$selectedRun->module_key]['name'] ?? $selectedRun->module_key }}</dd></div><div><dt>Status</dt><dd>{{ str_replace('_', ' ', ucfirst($selectedRun->status)) }}</dd></div><div><dt>Records</dt><dd>{{ number_format($selectedRun->total_records) }} total · {{ number_format($selectedRun->successful_records) }} succeeded · {{ number_format($selectedRun->skipped_records) }} skipped · {{ number_format($selectedRun->failed_records) }} failed</dd></div><div><dt>Performed by</dt><dd>{{ $selectedRun->performer?->name ?? '—' }}</dd></div><div><dt>Completed</dt><dd>{{ $selectedRun->completed_at?->timezone(config('app.timezone'))->format('d M Y, h:i A') ?? '—' }}</dd></div></dl>
                @if(($selectedRun->report['errors'] ?? []) !== [])<div class="transfer-detail-errors"><strong>Result details</strong><ul>@foreach($selectedRun->report['errors'] as $error)<li>Row {{ $error['row'] ?? '—' }}: {{ implode(' ', $error['errors'] ?? [$error['message'] ?? 'Transfer issue.']) }}</li>@endforeach</ul></div>@endif
                @if($selectedRun->direction === 'export')<button type="button" class="ui-button button button-primary" wire:click="downloadExport({{ $selectedRun->id }})">Download CSV</button>@elseif(($selectedRun->report['errors'] ?? []) !== [])<button type="button" class="ui-button button button-secondary" wire:click="downloadHistoryReport({{ $selectedRun->id }})">Download report</button>@endif
            </section>
        </div>
    @endif
</div>
