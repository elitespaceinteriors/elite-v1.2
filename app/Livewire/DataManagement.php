<?php

namespace App\Livewire;

use App\Http\Controllers\CsvTransferController;
use App\Models\DataTransferRun;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\ClientDirectoryService;
use App\Services\CsvTransferService;
use App\Services\DataTransferWizardService;
use App\Services\MboqCatalogService;
use App\Support\TablePagination;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class DataManagement extends Component
{
    use WithFileUploads;
    use WithPagination;

    public string $mode = 'import';
    public string $moduleKey = 'mboq_items';
    public int $step = 1;
    #[\Livewire\Attributes\Url(as: 'per_page', except: 10)]
    public int $perPage = 10;
    public $upload = null;
    public string $sourceFileName = '';
    public int $sourceFileSize = 0;
    public int $fileRowCount = 0;
    public int $headerRow = 1;
    /** @var list<string> */
    public array $sourceHeaders = [];
    /** @var list<?string> */
    public array $sampleValues = [];
    /** @var array<string, string> source index => destination field or skip */
    public array $mapping = [];
    /** @var array<string, mixed> */
    public array $validationResult = [];
    public string $previewFilter = 'all';
    public string $previewSearch = '';
    public array $selectedFields = [];
    public string $recordScope = 'all';
    public string $recordStatus = 'all';
    public string $dateFrom = '';
    public string $dateTo = '';
    public string $exportFileName = '';
    public string $runToken = '';
    public ?int $currentRunId = null;
    public ?int $selectedHistoryId = null;
    public string $historySearch = '';
    public string $historyDirection = 'all';
    public string $historyModule = 'all';
    public string $notice = '';
    public string $noticeTone = 'info';

    public function mount(DataTransferWizardService $transfers): void
    {
        $modules = $transfers->definitions(auth()->user());
        abort_if($modules === [], 403);
        $importable = array_filter($modules, static fn (array $module): bool => $module['can_import']);
        $exportable = array_filter($modules, static fn (array $module): bool => $module['can_export']);
        if ($importable === []) {
            abort_if($exportable === [], 403);
            $this->mode = 'export';
            $this->moduleKey = array_key_first($exportable);
        } else {
            $this->moduleKey = array_key_first($importable);
        }
        $this->runToken = (string) Str::uuid();
        $this->resetExportOptions($transfers, auth()->user());
    }

    public function updatedPerPage(): void
    {
        $this->perPage = TablePagination::normalize($this->perPage);
        $this->resetPage();
    }

    public function updatedUpload(): void
    {
        $this->resetValidation();
        $this->validationResult = [];
        $this->currentRunId = null;
        $this->runToken = (string) Str::uuid();
        $this->inspectUpload();
    }

    public function updatedHeaderRow(): void
    {
        if ($this->upload) $this->inspectUpload();
    }

    public function removeUpload(): void
    {
        $this->clearImportState();
        $this->runToken = (string) Str::uuid();
        $this->resetValidation();
    }

    public function changeMode(string $mode): void
    {
        abort_unless(in_array($mode, ['import', 'export'], true), 422);
        $modules = app(DataTransferWizardService::class)->definitions(auth()->user());
        $eligible = $mode === 'import'
            ? array_filter($modules, static fn (array $module): bool => $module['can_import'])
            : array_filter($modules, static fn (array $module): bool => $module['can_export']);
        abort_if($eligible === [], 403);
        $this->mode = $mode;
        if (! isset($eligible[$this->moduleKey])) $this->moduleKey = array_key_first($eligible);
        $this->step = 1;
        $this->resetValidation();
        $this->clearImportState();
        $this->currentRunId = null;
        $this->selectedHistoryId = null;
        $this->runToken = (string) Str::uuid();
        $this->notice = '';
        if ($mode === 'export') $this->resetExportOptions(app(DataTransferWizardService::class), auth()->user());
        $this->resetPage();
    }

    public function selectModule(string $module): void
    {
        $modules = app(DataTransferWizardService::class)->definitions(auth()->user());
        abort_unless(isset($modules[$module]), 403);
        abort_unless($this->mode === 'import' ? $modules[$module]['can_import'] : $modules[$module]['can_export'], 403);
        $this->moduleKey = $module;
        $this->step = 1;
        $this->resetValidation();
        $this->clearImportState();
        $this->currentRunId = null;
        $this->runToken = (string) Str::uuid();
        $this->recordScope = in_array($module, ['mboq_items'], true) ? 'active' : 'all';
        $this->recordStatus = 'all';
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->resetExportOptions(app(DataTransferWizardService::class), auth()->user());
    }

    public function autoMatch(): void
    {
        $this->assertCanImport();
        $fields = app(DataTransferWizardService::class)->importFields($this->moduleKey);
        $byKey = collect($fields)->keyBy(fn (array $field): string => $this->normalizeHeader($field['key']));
        $byLabel = collect($fields)->keyBy(fn (array $field): string => $this->normalizeHeader($field['label']));
        foreach ($this->sourceHeaders as $index => $header) {
            $normalized = $this->normalizeHeader($header);
            $match = $byKey->get($normalized) ?? $byLabel->get($normalized);
            if ($match === null && $this->moduleKey === 'mboq_items' && in_array($normalized, ['unit', 'unitofmeasure'], true)) $match = $byKey->get('unitcode');
            if ($match === null && $this->moduleKey === 'mboq_items' && $normalized === 'category') $match = $byKey->get('categoryslug');
            if ($match === null && $this->moduleKey === 'clients' && in_array($normalized, ['clientname', 'name'], true)) $match = $byKey->get('companyname');
            $this->mapping[(string) $index] = $match['key'] ?? 'skip';
        }
        $this->validationResult = [];
    }

    public function mapColumn(int $index, string $destination): void
    {
        abort_unless(isset($this->sourceHeaders[$index]), 422);
        $allowed = array_column(app(DataTransferWizardService::class)->importFields($this->moduleKey), 'key');
        abort_unless($destination === 'skip' || in_array($destination, $allowed, true), 403);
        $this->mapping[(string) $index] = $destination;
        $this->validationResult = [];
    }

    public function continueStep(DataTransferWizardService $transfers): void
    {
        $this->notice = '';
        if ($this->step >= 4) return;

        if ($this->mode === 'import') {
            $this->assertCanImport();
            if ($this->step === 1) {
                if (! $this->upload) throw ValidationException::withMessages(['upload' => 'Choose a CSV, XLS, or XLSX file before continuing.']);
                $this->inspectUpload();
            } elseif ($this->step === 2) {
                $this->assertMappingReady($transfers);
            } elseif ($this->step === 3) {
                $this->assertMappingReady($transfers);
                $this->validationResult = $transfers->validateImport($this->moduleKey, $this->upload->getRealPath(), $this->headerRow, $this->mapping, mb_strtolower($this->upload->getClientOriginalExtension()));
                $this->previewFilter = 'all';
                $this->previewSearch = '';
            }
        } else {
            $this->assertCanExport();
            if ($this->step === 1) {
                $this->validateExportFilters();
                if ($this->selectedFields === []) $this->resetExportOptions($transfers, auth()->user());
            } elseif ($this->step === 2) {
                $this->assertExportFieldsReady($transfers);
            } elseif ($this->step === 3) {
                $this->assertExportFieldsReady($transfers);
                $this->validateExportFilters();
                $this->validate(['exportFileName' => ['required', 'string', 'max:120', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*\.csv$/i']]);
                $this->validationResult['export_count'] = $transfers->count($this->moduleKey, auth()->user(), $this->exportFilters());
                $this->validationResult['export_preview'] = $transfers->previewExport($this->moduleKey, auth()->user(), $this->selectedFields, $this->exportFilters(), 5);
            }
        }

        $this->step++;
    }

    public function backStep(): void
    {
        if ($this->step > 1) $this->step--;
        $this->resetValidation();
    }

    public function cancelWizard(): void
    {
        $this->step = 1;
        $this->clearImportState();
        $this->selectedFields = [];
        $this->currentRunId = null;
        $this->selectedHistoryId = null;
        $this->runToken = (string) Str::uuid();
        $this->notice = 'The transfer was discarded.';
        $this->noticeTone = 'info';
        $this->resetValidation();
    }

    public function startAnother(): void
    {
        $this->step = 1;
        $this->clearImportState();
        $this->selectedFields = [];
        $this->currentRunId = null;
        $this->selectedHistoryId = null;
        $this->runToken = (string) Str::uuid();
        $this->notice = 'Ready to start another transfer.';
        $this->noticeTone = 'success';
    }

    public function reorderField(string $field, string $direction): void
    {
        $this->assertCanExport();
        abort_unless(in_array($direction, ['up', 'down'], true) && in_array($field, $this->selectedFields, true), 422);
        $position = array_search($field, $this->selectedFields, true);
        $next = $direction === 'up' ? $position - 1 : $position + 1;
        if ($next < 0 || $next >= count($this->selectedFields)) return;
        array_splice($this->selectedFields, $position, 1);
        array_splice($this->selectedFields, $next, 0, [$field]);
    }

    public function selectAllFields(): void
    {
        $this->assertCanExport();
        $this->selectedFields = app(DataTransferWizardService::class)->exportFieldKeys($this->moduleKey, auth()->user());
    }

    public function restoreDefaultFields(): void
    {
        $this->resetExportOptions(app(DataTransferWizardService::class), auth()->user());
    }

    public function deselectOptionalFields(): void
    {
        $required = app(DataTransferWizardService::class)->requiredExportFieldKeys($this->moduleKey, auth()->user());
        $this->selectedFields = array_values(array_intersect($this->selectedFields, $required));
    }

    public function updateHistoryFilters(): void
    {
        $this->resetPage();
    }

    public function viewTransfer(int $runId): void
    {
        $run = DataTransferRun::query()->findOrFail($runId);
        $this->authorizeRun($run);
        $this->selectedHistoryId = $run->id;
    }

    public function closeTransferDetails(): void
    {
        $this->selectedHistoryId = null;
    }

    public function downloadValidationReport(CsvTransferService $csv): StreamedResponse
    {
        $this->assertCanImport();
        abort_unless($this->validationResult !== [], 409);
        $rows = [];
        foreach ($this->validationResult['errors'] ?? [] as $error) {
            foreach ($error['errors'] as $message) $rows[] = [$error['row'], $message];
        }
        return $csv->download('validation-errors.csv', ['Row', 'Error'], $rows);
    }

    public function importValidated(CsvTransferController $controller, CsvTransferService $csv, DataTransferWizardService $transfers): void
    {
        $this->assertCanImport();
        abort_unless($this->step === 4 && $this->validationResult !== [], 409);
        if (($this->validationResult['eligible'] ?? 0) === 0) throw ValidationException::withMessages(['import' => 'There are no valid, non-duplicate rows eligible for import.']);

        $existing = DataTransferRun::query()->where('run_token', $this->runToken)->first();
        if ($existing) {
            $this->applyCompletedRun($existing);
            $this->notice = $existing->status === 'processing' ? 'This transfer is already being processed.' : 'This transfer has already been processed; it was not submitted again.';
            $this->noticeTone = 'info';
            return;
        }

        $module = $this->module();
        $run = null;
        try {
            $run = DataTransferRun::query()->create([
                'run_token' => $this->runToken, 'performed_by' => auth()->id(), 'module_key' => $this->moduleKey,
                'direction' => 'import', 'format' => 'csv', 'file_name' => $this->uploadName(), 'status' => 'processing',
                'total_records' => $this->validationResult['total'], 'report' => [],
            ]);
        } catch (QueryException $exception) {
            $run = DataTransferRun::query()->where('run_token', $this->runToken)->first();
            if (! $run) throw $exception;
            $this->applyCompletedRun($run);
            return;
        }

        $stagedRelative = 'data-transfers/staging/'.Str::uuid().'.csv';
        $stagedPath = Storage::disk('local')->path($stagedRelative);
        File::ensureDirectoryExists(dirname($stagedPath));

        try {
            $transfers->writeMappedCsv($this->moduleKey, $this->upload->getRealPath(), $this->headerRow, $this->mapping, $stagedPath, mb_strtolower($this->upload->getClientOriginalExtension()));
            $uploadedFile = new \Illuminate\Http\UploadedFile($stagedPath, 'mapped-import.csv', 'text/csv', UPLOAD_ERR_OK, true);
            $request = Request::create('/internal/data-management/import', 'POST', [], [], ['file' => $uploadedFile], ['HTTP_REFERER' => route('admin.data-management')]);
            $session = app('session.store');
            $request->setLaravelSession($session);
            $session->forget(['csv_summary', 'csv_module']);

            match ($this->moduleKey) {
                'mboq_items' => $controller->itemsImport($request, $csv, app(MboqCatalogService::class)),
                'catalog_categories' => $controller->categoriesImport($request, $csv),
                'catalog_units' => $controller->unitsImport($request, $csv),
                'clients' => $controller->clientsImport($request, $csv, app(ClientDirectoryService::class)),
                'users' => $controller->usersImport($request, $csv),
                default => throw ValidationException::withMessages(['module' => 'This data module does not support imports.']),
            };

            $summary = $session->get('csv_summary', ['imported' => 0, 'failed' => 0, 'skipped' => 0, 'errors' => []]);
            $status = ($summary['failed'] ?? 0) > 0 || ($summary['skipped'] ?? 0) > 0 ? 'completed_with_warnings' : 'completed';
            $run->forceFill([
                'status' => $status, 'successful_records' => (int) ($summary['imported'] ?? 0),
                'skipped_records' => (int) ($summary['skipped'] ?? 0), 'failed_records' => (int) ($summary['failed'] ?? 0),
                'report' => [
                    'errors' => $summary['errors'] ?? [], 'added' => (int) ($summary['added'] ?? 0), 'updated' => (int) ($summary['updated'] ?? 0), 'dry_run' => [
                        'valid' => $this->validationResult['valid'], 'warnings' => $this->validationResult['warnings'],
                        'duplicates' => $this->validationResult['duplicates'], 'updates' => $this->validationResult['updates'] ?? 0, 'invalid' => $this->validationResult['invalid'],
                    ],
                ],
                'completed_at' => now(),
            ])->save();
            app(AuditLogger::class)->record('data_transfer.import.completed', $run, [], [
                'module' => $this->moduleKey, 'successful_records' => $run->successful_records,
                'skipped_records' => $run->skipped_records, 'failed_records' => $run->failed_records,
            ]);
            $this->applyCompletedRun($run);
            $this->notice = 'Import finished: '.$run->successful_records.' added or updated, '.$run->skipped_records.' skipped, '.$run->failed_records.' failed.';
            $this->noticeTone = $run->failed_records > 0 ? 'warning' : 'success';
        } catch (Throwable $exception) {
            report($exception);
            if (app()->environment('testing')) throw $exception;
            $run->forceFill(['status' => 'failed', 'failed_records' => $this->validationResult['eligible'], 'report' => ['errors' => [['row' => 0, 'message' => 'The import could not be completed. See the application log for details.']], 'dry_run' => $this->validationSummary()], 'completed_at' => now()])->save();
            $this->applyCompletedRun($run);
            $this->addError('import', 'The import could not be completed. No sensitive diagnostic details are shown here.');
            $this->noticeTone = 'warning';
        } finally {
            if (is_file($stagedPath)) @unlink($stagedPath);
        }
    }

    public function exportData(CsvTransferService $csv, DataTransferWizardService $transfers): ?BinaryFileResponse
    {
        $this->assertCanExport();
        abort_unless($this->step === 4, 409);
        $this->assertExportFieldsReady($transfers);
        $this->validateExportFilters();
        $this->validate(['exportFileName' => ['required', 'string', 'max:120', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*\.csv$/i']]);

        $existing = DataTransferRun::query()->where('run_token', $this->runToken)->first();
        if ($existing) return $this->downloadRunFile($existing);

        $fileName = basename($this->exportFileName);
        $relativePath = 'data-transfers/exports/'.auth()->id().'/'.$this->runToken.'.csv';
        $absolutePath = Storage::disk('local')->path($relativePath);
        File::ensureDirectoryExists(dirname($absolutePath));
        $run = DataTransferRun::query()->create([
            'run_token' => $this->runToken, 'performed_by' => auth()->id(), 'module_key' => $this->moduleKey,
            'direction' => 'export', 'format' => 'csv', 'file_name' => $fileName, 'private_file_path' => $relativePath,
            'status' => 'processing', 'selected_fields' => $this->selectedFields, 'filters' => $this->exportFilters(),
        ]);

        try {
            $count = $csv->writeFile($absolutePath, $this->selectedFields, $transfers->exportRows($this->moduleKey, auth()->user(), $this->selectedFields, $this->exportFilters()));
            $run->forceFill(['status' => 'completed', 'total_records' => $count, 'successful_records' => $count, 'completed_at' => now()])->save();
            app(AuditLogger::class)->record('data_transfer.export.completed', $run, [], ['module' => $this->moduleKey, 'record_count' => $count, 'format' => 'csv', 'fields' => $this->selectedFields]);
            $this->currentRunId = $run->id;
            $this->selectedHistoryId = $run->id;
            $this->notice = "Export ready: {$count} records written to {$fileName}.";
            $this->noticeTone = 'success';
            return $this->downloadRunFile($run);
        } catch (Throwable $exception) {
            report($exception);
            $run->forceFill(['status' => 'failed', 'failed_records' => 1, 'private_file_path' => null, 'report' => ['errors' => [['row' => 0, 'message' => 'The export could not be completed.']], 'message' => 'See application logs for details.'], 'completed_at' => now()])->save();
            if (is_file($absolutePath)) @unlink($absolutePath);
            $this->addError('export', 'The export could not be completed. Review the selected filters and retry.');
            $this->noticeTone = 'warning';
            return null;
        }
    }

    public function downloadHistoryReport(int $runId, CsvTransferService $csv): StreamedResponse
    {
        $run = DataTransferRun::query()->findOrFail($runId);
        $this->authorizeRun($run);
        $rows = [];
        foreach (($run->report['errors'] ?? []) as $error) {
            $messages = $error['errors'] ?? [$error['message'] ?? 'Transfer failed.'];
            foreach ($messages as $message) $rows[] = [$error['row'] ?? 0, $message];
        }
        return $csv->download(Str::slug($run->file_name ?: 'transfer').'-report.csv', ['Row', 'Error'], $rows);
    }

    public function downloadExport(int $runId): BinaryFileResponse
    {
        $run = DataTransferRun::query()->findOrFail($runId);
        $this->authorizeRun($run);
        return $this->downloadRunFile($run);
    }

    public function applyPendingMigrations(): void
    {
        Gate::authorize('administration.system.manage');
        abort_if(Schema::hasTable('data_transfer_runs'), 409, 'Transfer history is already installed.');
        try {
            $exit = Artisan::call('migrate', [
                '--path' => 'database/migrations/2026_12_04_190000_create_data_transfer_runs_table.php',
                '--force' => true, '--no-interaction' => true,
            ]);
            if ($exit !== 0 || ! Schema::hasTable('data_transfer_runs')) throw new \RuntimeException('Pending migrations did not create the data transfer history table.');
            app(AuditLogger::class)->record('data_transfer.schema.migrated', null, [], ['table_ready' => true]);
            $this->notice = 'Pending migrations applied. The transfer wizard is ready.';
            $this->noticeTone = 'success';
        } catch (Throwable $exception) {
            report($exception);
            $this->addError('migration', 'The database update could not be completed. Check application logs before retrying.');
            $this->noticeTone = 'warning';
        }
    }

    public function render(DataTransferWizardService $transfers): \Illuminate\View\View
    {
        $modules = $transfers->definitions(auth()->user());
        abort_if($modules === [], 403);
        $module = $modules[$this->moduleKey] ?? reset($modules);
        $history = $this->historyPaginator($modules);
        $selectedRun = $this->selectedHistoryId ? DataTransferRun::query()->with('performer')->find($this->selectedHistoryId) : null;
        if ($selectedRun) $this->authorizeRun($selectedRun);
        $exportCount = $this->mode === 'export' && $this->step === 3
            ? $transfers->count($module['key'], auth()->user(), $this->exportFilters())
            : 0;

        return view('livewire.admin.data-management', [
            'modules' => $modules,
            'visibleModules' => $this->mode === 'import'
                ? array_filter($modules, static fn (array $item): bool => $item['can_import'])
                : array_filter($modules, static fn (array $item): bool => $item['can_export']),
            'module' => $module,
            'importFields' => $this->mode === 'import' && $module['can_import'] ? $transfers->importFields($module['key']) : [],
            'exportFields' => $transfers->exportFieldKeys($module['key'], auth()->user()),
            'requiredExportFields' => $transfers->requiredExportFieldKeys($module['key'], auth()->user()),
            'exportCount' => $exportCount,
            'migrationReady' => Schema::hasTable('data_transfer_runs'),
            'history' => $history,
            'selectedRun' => $selectedRun,
            'filteredPreview' => $this->filteredPreviewRows(),
            'rowCounts' => $this->wizardCounts($modules),
        ])->layout('components.layouts.app', ['title' => 'Import & Export Wizard']);
    }

    private function inspectUpload(): void
    {
        $this->assertCanImport();
        $this->validate(['upload' => ['required', 'file', 'max:'.DataTransferWizardService::MAX_FILE_KB]]);
        $extension = mb_strtolower($this->upload->getClientOriginalExtension());
        if (! in_array($extension, ['csv', 'xls', 'xlsx'], true)) {
            throw ValidationException::withMessages(['upload' => 'Supported formats are CSV, XLS, and XLSX. XLSB workbooks are not supported by the installed reader.']);
        }
        $parsed = app(DataTransferWizardService::class)->readImportFile($this->upload->getRealPath(), $extension, $this->headerRow);
        $this->sourceHeaders = $parsed['headers'];
        $this->sampleValues = $parsed['samples'];
        $this->fileRowCount = $parsed['total'];
        $this->mapping = [];
        foreach ($this->sourceHeaders as $index => $_header) $this->mapping[(string) $index] = 'skip';
        $this->autoMatch();
        $this->validationResult = [];
    }

    private function assertMappingReady(DataTransferWizardService $transfers): void
    {
        abort_unless($this->upload, 409, 'Choose a CSV, XLS, or XLSX file first.');
        $allowed = array_column($transfers->importFields($this->moduleKey), 'key');
        $destinations = array_values(array_filter($this->mapping, static fn ($value): bool => $value !== 'skip'));
        $errors = [];
        foreach ($transfers->expectedHeaders($this->moduleKey) as $field) {
            if (in_array($field, $transfers->requiredFieldKeys($this->moduleKey, auth()->user()), true) && ! in_array($field, $destinations, true)) $errors[] = "Map a column to {$field}.";
        }
        if (array_diff($destinations, $allowed)) $errors[] = 'One or more columns are mapped to an unsupported field.';
        if (count($destinations) !== count(array_unique($destinations))) $errors[] = 'Map each destination field only once.';
        if ($errors !== []) throw ValidationException::withMessages(['mapping' => $errors]);
    }

    private function assertCanImport(): void
    {
        $module = $this->module();
        abort_unless($module['can_import'], 403);
    }

    private function assertCanExport(): void
    {
        $module = app(DataTransferWizardService::class)->definitions(auth()->user())[$this->moduleKey] ?? null;
        abort_unless($module && $module['can_export'], 403);
    }

    private function assertExportFieldsReady(DataTransferWizardService $transfers): void
    {
        $allowed = $transfers->exportFieldKeys($this->moduleKey, auth()->user());
        $required = $transfers->requiredExportFieldKeys($this->moduleKey, auth()->user());
        $this->selectedFields = array_values(array_unique($this->selectedFields));
        abort_unless($this->selectedFields !== [] && ! array_diff($this->selectedFields, $allowed), 403);
        $missing = array_diff($required, $this->selectedFields);
        if ($missing !== []) throw ValidationException::withMessages(['selectedFields' => 'Keep the required identifier fields selected: '.implode(', ', $missing).'.']);
    }

    private function validateExportFilters(): void
    {
        $this->validate([
            'recordScope' => ['required', 'in:all,active,inactive,archived'],
            'recordStatus' => ['required', 'in:all,active,pending,disabled,draft,submitted,approved,returned'],
            'dateFrom' => ['nullable', 'date'], 'dateTo' => ['nullable', 'date', 'after_or_equal:dateFrom'],
        ]);
    }

    /** @return array<string,string> */
    private function exportFilters(): array
    {
        return [
            'scope' => $this->recordScope, 'status' => $this->recordStatus,
            'date_from' => $this->dateFrom, 'date_to' => $this->dateTo,
        ];
    }

    private function resetExportOptions(DataTransferWizardService $transfers, User $user): void
    {
        $fields = $transfers->definitions($user)[$this->moduleKey]['fields'] ?? [];
        $this->selectedFields = array_keys(array_filter($fields, static fn (array $field): bool => $field['export_default'] && ! ($field['import_only'] ?? false)));
        if ($this->exportFileName === '' || ! str_ends_with(mb_strtolower($this->exportFileName), '.csv')) {
            $this->exportFileName = Str::slug($this->moduleKey).'-'.now()->format('Ymd-His').'.csv';
        }
    }

    private function normalizeHeader(string $value): string
    {
        return mb_strtolower((string) preg_replace('/[^a-z0-9]+/i', '', Str::snake(trim($value))));
    }

    private function clearImportState(): void
    {
        $this->upload = null;
        $this->sourceFileName = '';
        $this->sourceFileSize = 0;
        $this->fileRowCount = 0;
        $this->headerRow = 1;
        $this->sourceHeaders = [];
        $this->sampleValues = [];
        $this->mapping = [];
        $this->validationResult = [];
        $this->previewFilter = 'all';
        $this->previewSearch = '';
    }

    private function module(): array
    {
        $modules = app(DataTransferWizardService::class)->definitions(auth()->user());
        abort_unless(isset($modules[$this->moduleKey]), 403);
        return $modules[$this->moduleKey];
    }

    private function uploadName(): string
    {
        return Str::limit(basename((string) $this->upload->getClientOriginalName()), 255, '');
    }

    private function validationSummary(): array
    {
        return array_intersect_key($this->validationResult, array_flip(['valid', 'warnings', 'duplicates', 'updates', 'invalid', 'eligible', 'total']));
    }

    private function applyCompletedRun(DataTransferRun $run): void
    {
        $this->currentRunId = $run->id;
        $this->selectedHistoryId = $run->id;
        $this->validationResult['import_result'] = [
            'successful' => $run->successful_records, 'skipped' => $run->skipped_records,
            'failed' => $run->failed_records, 'added' => (int) data_get($run->report, 'added', $run->successful_records),
            'updated' => (int) data_get($run->report, 'updated', 0), 'status' => $run->status,
        ];
    }

    private function authorizeRun(DataTransferRun $run): void
    {
        $modules = app(DataTransferWizardService::class)->definitions(auth()->user());
        abort_unless(isset($modules[$run->module_key]), 403);
        if (in_array($run->module_key, ['saved_quotations', 'purchase_orders'], true)
            && ! auth()->user()->hasPermission('quotations.view_all')
            && (int) $run->performed_by !== (int) auth()->id()) abort(403);
    }

    private function downloadRunFile(DataTransferRun $run): BinaryFileResponse
    {
        abort_unless($run->direction === 'export' && filled($run->private_file_path), 404);
        $this->authorizeRun($run);
        $path = Storage::disk('local')->path($run->private_file_path);
        abort_unless(is_file($path), 404);
        return response()->download($path, basename($run->file_name), ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function historyPaginator(array $modules): LengthAwarePaginator|array
    {
        if (! Schema::hasTable('data_transfer_runs')) return [];
        $moduleKeys = array_keys($modules);
        $query = DataTransferRun::query()->with('performer')->whereIn('module_key', $moduleKeys);
        if (! auth()->user()->hasPermission('quotations.view_all')) {
            $query->where(function ($scope): void {
                $scope->whereNotIn('module_key', ['saved_quotations', 'purchase_orders'])
                    ->orWhere('performed_by', auth()->id());
            });
        }
        if (in_array($this->historyDirection, ['import', 'export'], true)) $query->where('direction', $this->historyDirection);
        if ($this->historyModule !== 'all' && in_array($this->historyModule, $moduleKeys, true)) $query->where('module_key', $this->historyModule);
        if (filled($this->historySearch)) $query->where('file_name', 'like', '%'.str_replace(['%', '_'], ['\\%', '\\_'], $this->historySearch).'%');
        return $query->latest('created_at')->paginate(TablePagination::normalize($this->perPage));
    }

    private function filteredPreviewRows(): array
    {
        $rows = $this->validationResult['preview'] ?? [];
        if ($this->previewFilter !== 'all') $rows = array_filter($rows, fn (array $row): bool => $row['status'] === $this->previewFilter);
        if (filled($this->previewSearch)) {
            $term = mb_strtolower(trim($this->previewSearch));
            $rows = array_filter($rows, fn (array $row): bool => str_contains(mb_strtolower(json_encode($row['data'], JSON_UNESCAPED_UNICODE) ?: ''), $term));
        }
        return array_values($rows);
    }

    private function wizardCounts(array $modules): array
    {
        return [
            'import' => count(array_filter($modules, fn (array $module): bool => $module['can_import'])),
            'export' => count($modules),
        ];
    }
}
