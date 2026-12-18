<?php

namespace App\Services;

use App\Models\BillingUnit;
use App\Models\Client;
use App\Models\MboqCategory;
use App\Models\MboqItem;
use App\Models\PurchaseOrder;
use App\Models\QuotationFamily;
use App\Models\QuotationRevision;
use App\Models\User;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Generator;

final class DataTransferWizardService
{
    public const MAX_FILE_KB = 10240;
    public const MAX_ROWS = 5000;
    public const MAX_COLUMNS = 80;
    public const MAX_HEADER_ROW = 20;

    /** @return array<string, array<string, mixed>> */
    public function definitions(User $user): array
    {
        $modules = [
            'mboq_items' => $this->module('MBOQ Items', 'inventory_2', 'Blank item codes create new items with an assigned category code. Matching item codes update non-empty catalog fields; proposed rates enter review and are never auto-approved.', 'mboq.items.view', 'mboq.items.create', [
                'item_code' => $this->field('Item code (leave blank to create a new item)'), 'legacy_identifier' => $this->field('Legacy identifier'),
                'title' => $this->field('Title', true), 'description' => $this->field('Description'),
                'category_slug' => $this->field('Category slug'), 'unit_code' => $this->field('Billing unit code'),
                'internal_notes' => $this->field('Internal notes'),
                'id' => $this->field('Record ID', false, true), 'historical_rate' => $this->field('Historical rate', false, true),
                'reviewed_rate' => $this->field('Reviewed rate', false, true), 'approval_status' => $this->field('Rate approval status', false, true),
                'rate_locked' => $this->field('Rate locked', false, true), 'created_at' => $this->field('Created at', false, true), 'updated_at' => $this->field('Updated at', false, true),
            ], ['item_code', 'legacy_identifier', 'title', 'description', 'category_slug', 'unit_code', 'internal_notes'], 'mboq.items.csv-sample'),
            'catalog_categories' => $this->module('Catalog Categories', 'category', 'Category codes, names and slugs. Existing codes, names or slugs are skipped.', 'mboq.catalog_reference.view', 'administration.system.manage', [
                'code' => $this->field('Category code', true), 'name' => $this->field('Name', true), 'slug' => $this->field('Slug'), 'is_active' => $this->field('Active'), 'sort_order' => $this->field('Sort order'),
                'id' => $this->field('Record ID', false, true), 'created_at' => $this->field('Created at', false, true), 'updated_at' => $this->field('Updated at', false, true),
            ], ['code', 'name', 'slug', 'is_active', 'sort_order'], 'catalog.categories.csv-sample'),
            'catalog_units' => $this->module('Billing Units', 'straighten', 'Billing unit codes and labels used by catalog items. Existing codes are skipped.', 'mboq.catalog_reference.view', 'administration.system.manage', [
                'code' => $this->field('Code', true), 'label' => $this->field('Label', true), 'is_active' => $this->field('Active'),
                'id' => $this->field('Record ID', false, true), 'created_at' => $this->field('Created at', false, true), 'updated_at' => $this->field('Updated at', false, true),
            ], ['code', 'label', 'is_active'], 'catalog.units.csv-sample'),
            'clients' => $this->module('Clients', 'groups', 'Client and contact details. Existing GSTIN values are skipped. Contacts are represented as JSON in one CSV cell.', 'clients.view', 'clients.manage', [
                'company_name' => $this->field('Company name', true), 'legacy_identifier' => $this->field('Legacy identifier'),
                'billing_address' => $this->field('Billing address'), 'site_address' => $this->field('Site address'),
                'gstin' => $this->field('GSTIN'), 'internal_remarks' => $this->field('Internal remarks'), 'contacts_json' => $this->field('Contacts JSON'),
                'id' => $this->field('Record ID', false, true), 'is_active' => $this->field('Active', false, true), 'created_at' => $this->field('Created at', false, true), 'updated_at' => $this->field('Updated at', false, true),
            ], ['company_name', 'legacy_identifier', 'billing_address', 'site_address', 'gstin', 'internal_remarks', 'contacts_json'], 'clients.csv-sample'),
            'users' => $this->module('Users', 'manage_accounts', 'Names and email addresses only. Imported users remain pending with no Entra identity, password, role, or permission assignment.', 'administration.users-or-permissions.manage', 'administration.users.manage', [
                'name' => $this->field('Name', true), 'email' => $this->field('Email', true),
                'id' => $this->field('Record ID', false, true), 'status' => $this->field('Account status', false, true),
                'last_successful_login_at' => $this->field('Last successful sign-in', false, true), 'created_at' => $this->field('Created at', false, true),
            ], ['name', 'email'], 'admin.users.csv-sample'),
            'saved_quotations' => $this->module('Saved Quotations', 'request_quote', 'Export committed quotation revisions with their client name, commercial terms, line items and historical totals. Import is disabled to protect numbering and approval history.', 'quotations.view_all', null, [
                'quotation_number' => $this->field('Quotation number', false, true), 'revision_number' => $this->field('Revision number', false, true),
                'legacy_identifier' => $this->field('Legacy identifier', false, true), 'client_id' => $this->field('Client record ID', false, true),
                'client_name' => $this->field('Client name', false, true), 'project_name' => $this->field('Project', false, true),
                'location' => $this->field('Location', false, true), 'subject' => $this->field('Subject', false, true), 'reference' => $this->field('Reference', false, true),
                'quotation_date' => $this->field('Quotation date', false, true), 'review_status' => $this->field('Review status', false, true),
                'commercial_status' => $this->field('Commercial status', false, true), 'terms' => $this->field('Terms', false, true),
                'inclusions' => $this->field('Inclusions', false, true), 'exclusions' => $this->field('Exclusions', false, true),
                'subtotal' => $this->field('Subtotal', false, true), 'tax_percent' => $this->field('Tax percent', false, true),
                'tax_amount' => $this->field('Tax amount', false, true), 'grand_total' => $this->field('Grand total', false, true),
                'has_unapproved_rates' => $this->field('Contains unapproved rates', false, true), 'line_items_json' => $this->field('Line items and custom text', false, true),
                'committed_at' => $this->field('Committed at', false, true),
            ], [], null),
            'purchase_orders' => $this->module('Purchase Orders', 'receipt_long', 'Export customer PO numbers, linked quotation revision, accepted commercial snapshot, line items and amendments. Import is disabled to protect immutable relationships and records.', 'purchase_orders.view', null, [
                'po_number' => $this->field('PO number', false, true), 'legacy_identifier' => $this->field('Legacy identifier', false, true),
                'received_date' => $this->field('Received date', false, true), 'client_id' => $this->field('Client record ID', false, true),
                'client_name' => $this->field('Client name', false, true), 'quotation_number' => $this->field('Quotation number', false, true),
                'revision_number' => $this->field('Quotation revision', false, true), 'project_name' => $this->field('Project', false, true),
                'subject' => $this->field('Subject', false, true), 'subtotal' => $this->field('Accepted subtotal', false, true),
                'tax_percent' => $this->field('Accepted tax percent', false, true), 'tax_amount' => $this->field('Accepted tax amount', false, true),
                'grand_total' => $this->field('Accepted grand total', false, true), 'po_value' => $this->field('Customer PO value', false, true),
                'gst_percentage' => $this->field('Customer PO GST percent', false, true), 'gst_included' => $this->field('Customer PO GST included', false, true),
                'po_subtotal' => $this->field('Customer PO subtotal', false, true), 'po_gst_amount' => $this->field('Customer PO GST amount', false, true),
                'po_total_value' => $this->field('Customer PO total value', false, true), 'line_items_json' => $this->field('Accepted line items', false, true),
                'amendments_json' => $this->field('Amendment history', false, true), 'attachment_present' => $this->field('Customer attachment present', false, true),
                'created_at' => $this->field('Recorded at', false, true),
            ], [], null),
        ];

        if ($user->hasPermission('mboq.rates.edit')) {
            $modules['mboq_items']['fields']['proposed_rate'] = $this->field('Proposed selling rate');
            $modules['mboq_items']['fields']['proposed_rate']['import_only'] = true;
        }

        $visible = [];
        foreach ($modules as $key => $module) {
            if (! $this->canViewModule($key, $user)) continue;

            if ($key === 'mboq_items' && ! $user->hasPermission('mboq.rates.view')) {
                foreach (['historical_rate', 'reviewed_rate', 'approval_status', 'rate_locked'] as $sensitiveRateField) unset($module['fields'][$sensitiveRateField]);
            }
            $module['key'] = $key;
            $module['can_import'] = is_string($module['import_permission']) && $user->hasPermission('data.import') && $user->hasPermission($module['import_permission']);
            $module['can_export'] = $user->hasPermission('data.export');
            if ($key === 'mboq_items' && $user->hasPermission('mboq.rates.edit')) {
                $module['importFields'][] = 'proposed_rate';
            }
            $module['count'] = $this->count($key, $user);
            $visible[$key] = $module;
        }

        return $visible;
    }

    /** @return list<array{key:string,label:string,required:bool}> */
    public function importFields(string $module): array
    {
        $expected = $this->expectedHeaders($module);
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        $definitions = $this->definitions($user);
        abort_unless(isset($definitions[$module]) && $definitions[$module]['can_import'], 403);

        return array_map(fn (string $key): array => ['key' => $key, 'label' => $definitions[$module]['fields'][$key]['label'], 'required' => $definitions[$module]['fields'][$key]['required']], $expected);
    }

    /** @return list<string> */
    public function expectedHeaders(string $module): array
    {
        $headers = match ($module) {
            'mboq_items' => ['item_code', 'legacy_identifier', 'title', 'description', 'category_slug', 'unit_code', 'internal_notes'],
            'catalog_categories' => ['code', 'name', 'slug', 'is_active', 'sort_order'],
            'catalog_units' => ['code', 'label', 'is_active'],
            'clients' => ['company_name', 'legacy_identifier', 'billing_address', 'site_address', 'gstin', 'internal_remarks', 'contacts_json'],
            'users' => ['name', 'email'],
            default => throw ValidationException::withMessages(['module' => 'This module does not support imports.']),
        };
        if ($module === 'mboq_items' && auth()->user()?->hasPermission('mboq.rates.edit')) $headers[] = 'proposed_rate';
        return $headers;
    }

    /** @return array{headers:list<string>,samples:list<?string>,rows:list<list<?string>>,row_numbers:list<int>,total:int} */
    public function readCsv(string $path, int $headerRow): array
    {
        if ($headerRow < 1 || $headerRow > self::MAX_HEADER_ROW) throw ValidationException::withMessages(['headerRow' => 'Header row must be between 1 and '.self::MAX_HEADER_ROW.'.']);
        $contents = file_get_contents($path);
        if ($contents === false) throw ValidationException::withMessages(['upload' => 'The uploaded file could not be read.']);

        // Livewire serializes the validation preview as JSON. Legacy CSV files
        // exported from Windows commonly use Windows-1252, so normalize the
        // source before any cell values enter public component state.
        if (str_starts_with($contents, "\xFF\xFE")) {
            $contents = mb_convert_encoding(substr($contents, 2), 'UTF-8', 'UTF-16LE');
        } elseif (str_starts_with($contents, "\xFE\xFF")) {
            $contents = mb_convert_encoding(substr($contents, 2), 'UTF-8', 'UTF-16BE');
        } elseif (str_starts_with($contents, "\xEF\xBB\xBF")) {
            $contents = substr($contents, 3);
        } elseif (! mb_check_encoding($contents, 'UTF-8')) {
            $contents = mb_convert_encoding($contents, 'UTF-8', 'Windows-1252');
        }

        if (! mb_check_encoding($contents, 'UTF-8')) {
            throw ValidationException::withMessages(['upload' => 'The CSV file contains text that cannot be safely converted to UTF-8. Save it as UTF-8 CSV and try again.']);
        }

        $stream = fopen('php://temp', 'w+b');
        if ($stream === false || fwrite($stream, $contents) !== strlen($contents)) {
            if (is_resource($stream)) fclose($stream);
            throw ValidationException::withMessages(['upload' => 'The uploaded file could not be prepared for reading.']);
        }
        rewind($stream);

        try {
            $line = 0;
            while ($line < $headerRow && ($cells = fgetcsv($stream, 0, ',', '"', '\\')) !== false) $line++;
            if ($line !== $headerRow || ! is_array($cells ?? null)) throw ValidationException::withMessages(['upload' => 'The selected header row does not exist.']);
            $cells[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) ($cells[0] ?? '')) ?? (string) ($cells[0] ?? '');
            $headers = array_map(static fn ($cell, $index): string => trim((string) $cell) !== '' ? trim((string) $cell) : 'Column '.($index + 1), $cells, array_keys($cells));
            if ($headers === [] || count($headers) > self::MAX_COLUMNS || count($headers) !== count(array_unique($headers))) {
                throw ValidationException::withMessages(['upload' => 'The file must have between 1 and '.self::MAX_COLUMNS.' uniquely named columns. Rename blank or duplicate headers before continuing.']);
            }

            $samples = [];
            $rows = [];
            $rowNumbers = [];
            $total = 0;
            $physicalRow = $headerRow;
            while (($row = fgetcsv($stream, 0, ',', '"', '\\')) !== false) {
                $physicalRow++;
                if ($row === [null] || array_filter($row, static fn ($value): bool => trim((string) $value) !== '') === []) continue;
                $total++;
                if ($total > self::MAX_ROWS) throw ValidationException::withMessages(['upload' => 'A CSV import can contain at most '.self::MAX_ROWS.' data rows.']);
                $normalized = array_map(static fn ($value): ?string => $value === null ? null : trim((string) $value), $row);
                if ($samples === []) $samples = $normalized;
                $rows[] = $normalized;
                $rowNumbers[] = $physicalRow;
            }

            return ['headers' => $headers, 'samples' => $samples, 'rows' => $rows, 'row_numbers' => $rowNumbers, 'total' => $total];
        } finally {
            fclose($stream);
        }
    }

    /** @return array{headers:list<string>,samples:list<?string>,rows:list<list<?string>>,row_numbers:list<int>,total:int} */
    public function readImportFile(string $path, string $extension, int $headerRow): array
    {
        $extension = mb_strtolower($extension);
        if ($extension === 'csv') return $this->readCsv($path, $headerRow);
        if (! in_array($extension, ['xls', 'xlsx'], true)) {
            throw ValidationException::withMessages(['upload' => 'Supported formats are CSV, XLS, and XLSX. XLSB workbooks are not supported by the installed reader.']);
        }
        if ($headerRow < 1 || $headerRow > self::MAX_HEADER_ROW) throw ValidationException::withMessages(['headerRow' => 'Header row must be between 1 and '.self::MAX_HEADER_ROW.'.']);

        try {
            $reader = IOFactory::createReader($extension === 'xls' ? IOFactory::READER_XLS : IOFactory::READER_XLSX);
            $reader->setReadDataOnly(true);
            $reader->setReadEmptyCells(false);
            $reader->setReadFilter(new class($headerRow) implements IReadFilter
            {
                public function __construct(private readonly int $headerRow) {}

                public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
                {
                    return $row <= $this->headerRow + DataTransferWizardService::MAX_ROWS + 1
                        && Coordinate::columnIndexFromString($columnAddress) <= DataTransferWizardService::MAX_COLUMNS + 1;
                }
            });
            $spreadsheet = $reader->load($path);
        } catch (\Throwable $exception) {
            report($exception);
            throw ValidationException::withMessages(['upload' => 'The uploaded spreadsheet is invalid, damaged, or uses an unsupported workbook feature. Save it as XLS or XLSX and try again.']);
        }

        try {
            $sheet = $spreadsheet->getActiveSheet();
            $rawHeaders = [];
            for ($column = 1; $column <= self::MAX_COLUMNS + 1; $column++) {
                $cell = $sheet->getCell(Coordinate::stringFromColumnIndex($column).$headerRow);
                if ($cell->getDataType() === \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_FORMULA) {
                    throw ValidationException::withMessages(['upload' => 'Formula cells are not accepted. Replace formulas with their values before importing.']);
                }
                $rawHeaders[] = $this->spreadsheetValue($cell->getValue());
            }
            while ($rawHeaders !== [] && end($rawHeaders) === null) array_pop($rawHeaders);
            if (count($rawHeaders) > self::MAX_COLUMNS) throw ValidationException::withMessages(['upload' => 'A spreadsheet can contain at most '.self::MAX_COLUMNS.' columns.']);
            $headers = array_map(static fn ($cell, $index): string => $cell !== null && trim($cell) !== '' ? trim($cell) : 'Column '.($index + 1), $rawHeaders, array_keys($rawHeaders));
            if ($headers === [] || count($headers) !== count(array_unique($headers))) {
                throw ValidationException::withMessages(['upload' => 'The file must have between 1 and '.self::MAX_COLUMNS.' uniquely named columns. Rename blank or duplicate headers before continuing.']);
            }

            $samples = [];
            $rows = [];
            $rowNumbers = [];
            $total = 0;
            $lastRow = $headerRow + self::MAX_ROWS + 1;
            for ($rowNumber = $headerRow + 1; $rowNumber <= $lastRow; $rowNumber++) {
                $cells = [];
                $nonEmpty = false;
                for ($column = 1; $column <= count($headers) + 1; $column++) {
                    $cell = $sheet->getCell(Coordinate::stringFromColumnIndex($column).$rowNumber);
                    if ($cell->getDataType() === \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_FORMULA) {
                        throw ValidationException::withMessages(['upload' => "Formula cells are not accepted (row {$rowNumber}). Replace formulas with their values before importing."]);
                    }
                    $value = $this->spreadsheetValue($cell->getValue());
                    if ($column > count($headers) && $value !== null) {
                        throw ValidationException::withMessages(['upload' => "Row {$rowNumber} contains data beyond the selected header columns."]);
                    }
                    if ($column <= count($headers)) {
                        $cells[] = $value;
                        $nonEmpty = $nonEmpty || $value !== null;
                    }
                }
                if (! $nonEmpty) continue;
                $total++;
                if ($total > self::MAX_ROWS) throw ValidationException::withMessages(['upload' => 'An import can contain at most '.self::MAX_ROWS.' data rows.']);
                $samples = $samples === [] ? $cells : $samples;
                $rows[] = $cells;
                $rowNumbers[] = $rowNumber;
            }

            return ['headers' => $headers, 'samples' => $samples, 'rows' => $rows, 'row_numbers' => $rowNumbers, 'total' => $total];
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    private function spreadsheetValue(mixed $value): ?string
    {
        if ($value === null) return null;
        if (is_bool($value)) return $value ? '1' : '0';
        if (is_int($value) || is_float($value)) return (string) $value;
        if (! is_string($value)) throw ValidationException::withMessages(['upload' => 'The spreadsheet contains an unsupported cell value.']);
        if (! mb_check_encoding($value, 'UTF-8')) throw ValidationException::withMessages(['upload' => 'The spreadsheet contains text that cannot be safely converted to UTF-8.']);
        $value = trim($value);
        return $value === '' ? null : $value;
    }

    /** @param array<string, string> $mapping source column index => destination key or skip
     *  @return array{headers:list<string>,total:int,valid:int,warnings:int,duplicates:int,invalid:int,eligible:int,preview:list<array<string,mixed>>,errors:list<array{row:int,errors:list<string>}>}
     */
    public function validateImport(string $module, string $path, int $headerRow, array $mapping, string $extension = 'csv'): array
    {
        $parsed = $this->readImportFile($path, $extension, $headerRow);
        $fields = $this->importFields($module);
        $required = collect($fields)->filter(fn (array $field): bool => $field['required'])->pluck('key')->all();
        $destinations = array_values(array_filter($mapping, static fn ($key): bool => $key !== 'skip' && is_string($key)));
        $errors = [];
        foreach ($required as $key) if (! in_array($key, $destinations, true)) $errors[] = "Map a source column to required field {$key}.";
        if (count($destinations) !== count(array_unique($destinations))) $errors[] = 'Each destination field can be mapped only once.';
        if ($errors !== []) throw ValidationException::withMessages(['mapping' => $errors]);

        $mappedRows = [];
        foreach ($parsed['rows'] as $offset => $cells) {
            $mapped = [];
            foreach ($mapping as $sourceIndex => $destination) {
                if ($destination === 'skip' || ! is_string($destination)) continue;
                $mapped[$destination] = $cells[(int) $sourceIndex] ?? null;
            }
            $mappedRows[] = ['row' => $parsed['row_numbers'][$offset], 'shape_valid' => count($cells) === count($parsed['headers']), 'data' => $mapped];
        }

        $mappedData = array_column($mappedRows, 'data');
        $existing = $this->existingKeys($module, $mappedData);
        $referenceSets = $this->importReferenceSets($module, $mappedData);
        $seen = [];
        $valid = $warnings = $duplicates = $updates = $invalid = 0;
        $preview = [];
        $errorRows = [];
        $hasUnmappedColumns = count(array_filter($mapping, static fn ($value): bool => $value === 'skip')) > 0;

        foreach ($mappedRows as $entry) {
            $data = $this->normalizeImportRow($module, $entry['data']);
            $rowErrors = $entry['shape_valid'] ? $this->validateImportRow($module, $data, $referenceSets) : ['This row has a different number of columns than the selected header row.'];
            if ($rowErrors === [] && $module === 'mboq_items' && filled($data['item_code'] ?? null) && ! isset($existing[$data['item_code']])) {
                $rowErrors[] = 'No existing MBOQ item matches this code. Leave the item code blank to create a new item.';
            }
            if ($rowErrors !== []) {
                $invalid++;
                $errorRows[] = ['row' => $entry['row'], 'errors' => $rowErrors];
                $rowStatus = 'invalid';
            } else {
                $valid++;
                $duplicateKeys = $this->rowDuplicateKeys($module, $data);
                $alreadyInFile = array_intersect(array_keys($seen), $duplicateKeys) !== [];
                $matchesExisting = array_intersect(array_keys($existing), $duplicateKeys) !== [];
                if ($alreadyInFile) {
                    $duplicates++;
                    $rowStatus = 'duplicate';
                } elseif ($module === 'mboq_items' && $matchesExisting && auth()->user()?->hasPermission('mboq.items.update')) {
                    $updates++;
                    $rowStatus = 'update';
                    foreach ($duplicateKeys as $duplicateKey) $seen[$duplicateKey] = true;
                } elseif ($matchesExisting) {
                    $duplicates++;
                    $rowStatus = 'duplicate';
                } else {
                    foreach ($duplicateKeys as $duplicateKey) $seen[$duplicateKey] = true;
                    $rowStatus = $hasUnmappedColumns ? 'warning' : 'valid';
                    if ($hasUnmappedColumns) $warnings++;
                }
            }

            $preview[] = ['number' => $entry['row'], 'data' => $data, 'status' => $rowStatus, 'errors' => $rowErrors];
        }

        return [
            'headers' => $parsed['headers'], 'total' => $parsed['total'], 'valid' => $valid, 'warnings' => $warnings,
            'duplicates' => $duplicates, 'updates' => $updates, 'invalid' => $invalid, 'eligible' => max(0, $valid - $duplicates),
            'preview' => $preview, 'errors' => $errorRows,
        ];
    }

    /** @param array<string, string> $mapping */
    public function writeMappedCsv(string $module, string $sourcePath, int $headerRow, array $mapping, string $targetPath, string $extension = 'csv'): void
    {
        $parsed = $this->readImportFile($sourcePath, $extension, $headerRow);
        $expected = $this->expectedHeaders($module);
        $destination = fopen($targetPath, 'wb');
        if ($destination === false) throw new \RuntimeException('A private staging file could not be created.');
        try {
            fputcsv($destination, $expected, ',', '"', '\\');
            foreach ($parsed['rows'] as $rowIndex => $cells) {
                $mapped = array_fill_keys($expected, null);
                if (count($cells) === count($parsed['headers'])) {
                    foreach ($mapping as $index => $field) {
                        if ($field !== 'skip' && in_array($field, $expected, true)) $mapped[$field] = $cells[(int) $index] ?? null;
                    }
                }
                fputcsv($destination, array_values($mapped), ',', '"', '\\');
            }
        } finally {
            fclose($destination);
        }
    }

    /** @param list<string> $selectedFields @param array<string,string> $filters
     * @return Generator<int, list<string|int|float|null>>
     */
    public function exportRows(string $module, User $user, array $selectedFields, array $filters): Generator
    {
        $available = $this->definitions($user)[$module]['fields'] ?? [];
        abort_unless($selectedFields !== [] && ! array_diff($selectedFields, array_keys($available)), 403);
        foreach ($this->exportQuery($module, $user, $filters)->lazyById(250) as $record) {
            $values = $this->exportRecord($module, $record);
            yield array_map(fn (string $field): string|int|float|null => $values[$field] ?? null, $selectedFields);
        }
    }

    public function count(string $module, User $user, array $filters = []): int
    {
        return $this->exportQuery($module, $user, $filters)->count();
    }

    /** @param list<string> $selectedFields @return list<array<string, mixed>> */
    public function previewExport(string $module, User $user, array $selectedFields, array $filters, int $limit = 5): array
    {
        $allowed = $this->exportFieldKeys($module, $user);
        abort_unless($selectedFields !== [] && ! array_diff($selectedFields, $allowed), 403);
        return $this->exportQuery($module, $user, $filters)->limit(min(max($limit, 1), 20))->get()
            ->map(fn ($record): array => array_intersect_key($this->exportRecord($module, $record), array_fill_keys($selectedFields, true)))
            ->all();
    }

    /** @return Builder<\Illuminate\Database\Eloquent\Model> */
    public function exportQuery(string $module, User $user, array $filters = []): Builder
    {
        abort_unless($this->canViewModule($module, $user), 403);

        return match ($module) {
            'mboq_items' => MboqItem::query()->with(['category', 'unit', 'source', 'latestApprovedRate'])
                ->when(($filters['scope'] ?? 'active') === 'archived', fn (Builder $query) => $query->whereNotNull('archived_at'))
                ->when(($filters['scope'] ?? 'active') === 'active', fn (Builder $query) => $query->whereNull('archived_at'))
                ->orderBy('id'),
            'catalog_categories' => MboqCategory::query()->when(in_array(($filters['scope'] ?? 'all'), ['active', 'inactive'], true), fn (Builder $query) => $query->where('is_active', ($filters['scope'] ?? '') === 'active'))->orderBy('id'),
            'catalog_units' => BillingUnit::query()->when(in_array(($filters['scope'] ?? 'all'), ['active', 'inactive'], true), fn (Builder $query) => $query->where('is_active', ($filters['scope'] ?? '') === 'active'))->orderBy('id'),
            'clients' => Client::query()->with('contacts')->when(($filters['scope'] ?? 'all') === 'active', fn (Builder $query) => $query->where('is_active', true))->when(($filters['scope'] ?? 'all') === 'inactive', fn (Builder $query) => $query->where('is_active', false))->orderBy('id'),
            'users' => User::query()->when(in_array(($filters['status'] ?? 'all'), ['active', 'pending', 'disabled'], true), fn (Builder $query) => $query->where('status', $filters['status']))->orderBy('id'),
            'saved_quotations' => $this->quotationQuery($user, $filters),
            'purchase_orders' => $this->purchaseOrderQuery($user, $filters),
            default => throw ValidationException::withMessages(['module' => 'This data module is not available for export.']),
        };
    }

    /** @return list<string> */
    public function exportFieldKeys(string $module, User $user): array
    {
        $fields = $this->definitions($user)[$module]['fields'] ?? [];
        return array_keys(array_filter($fields, static fn (array $field): bool => ! ($field['import_only'] ?? false)));
    }

    /** @return list<string> */
    public function requiredFieldKeys(string $module, User $user): array
    {
        $fields = $this->definitions($user)[$module]['fields'] ?? [];
        return array_keys(array_filter($fields, static fn (array $definition): bool => $definition['required']));
    }

    /** @return list<string> */
    public function requiredExportFieldKeys(string $module, User $user): array
    {
        $required = match ($module) {
            'mboq_items' => ['item_code'], 'catalog_categories' => ['id', 'code', 'name'], 'catalog_units' => ['id', 'code'],
            'clients' => ['id', 'company_name'], 'users' => ['id', 'email'],
            'saved_quotations' => ['quotation_number', 'revision_number'], 'purchase_orders' => ['po_number'], default => [],
        };
        return array_values(array_intersect($required, $this->exportFieldKeys($module, $user)));
    }

    /** @return array<string, bool> */
    private function existingKeys(string $module, array $rows): array
    {
        $values = match ($module) {
            'mboq_items' => collect($rows)->pluck('item_code')->filter()->unique()->values()->all(),
            'catalog_categories' => collect($rows)->flatMap(fn (array $row) => [mb_strtoupper(trim((string) ($row['code'] ?? ''))), trim((string) ($row['name'] ?? '')), Str::slug((string) (($row['slug'] ?? '') ?: ($row['name'] ?? '')))])
                ->filter()->unique()->values()->all(),
            'catalog_units' => collect($rows)->pluck('code')->filter()->map(fn ($value) => mb_strtoupper(trim((string) $value)))->unique()->values()->all(),
            'clients' => collect($rows)->pluck('gstin')->filter()->map(fn ($value) => mb_strtoupper(trim((string) $value)))->unique()->values()->all(),
            'users' => collect($rows)->pluck('email')->filter()->map(fn ($value) => mb_strtolower(trim((string) $value)))->unique()->values()->all(),
            default => [],
        };
        if ($values === []) return [];

        $found = match ($module) {
            'mboq_items' => MboqItem::query()->whereIn('item_code', $values)->pluck('item_code')->all(),
            'catalog_categories' => MboqCategory::query()->whereIn('code', $values)->orWhereIn('name', $values)->orWhereIn('slug', $values)->get(['code', 'name', 'slug'])->flatMap(fn (MboqCategory $row) => [mb_strtoupper($row->code), $row->name, $row->slug])->all(),
            'catalog_units' => BillingUnit::query()->whereIn('code', $values)->pluck('code')->all(),
            'clients' => Client::withTrashed()->whereIn('gstin', $values)->pluck('gstin')->all(),
            'users' => User::query()->whereIn(DB::raw('LOWER(email)'), $values)->pluck('email')->map(fn ($value) => mb_strtolower($value))->all(),
            default => [],
        };

        return array_fill_keys($found, true);
    }

    /** @param list<array<string, ?string>> $rows @return array{category_slugs:array<string, bool>,unit_codes:array<string, bool>} */
    private function importReferenceSets(string $module, array $rows): array
    {
        if ($module !== 'mboq_items') return ['category_slugs' => [], 'unit_codes' => []];

        $categorySlugs = collect($rows)->pluck('category_slug')->filter()->unique()->values();
        $unitCodes = collect($rows)->pluck('unit_code')->filter()->unique()->values();
        $activeCategorySlugs = [];
        $activeUnitCodes = [];

        foreach ($categorySlugs->chunk(500) as $batch) {
            foreach (MboqCategory::query()->where('is_active', true)->whereIn('slug', $batch)->pluck('slug') as $slug) {
                $activeCategorySlugs[(string) $slug] = true;
            }
        }
        foreach ($unitCodes->chunk(500) as $batch) {
            foreach (BillingUnit::query()->where('is_active', true)->whereIn('code', $batch)->pluck('code') as $code) {
                $activeUnitCodes[(string) $code] = true;
            }
        }

        return ['category_slugs' => $activeCategorySlugs, 'unit_codes' => $activeUnitCodes];
    }

    /** @return list<string> */
    private function rowDuplicateKeys(string $module, array $data): array
    {
        $values = match ($module) {
            'mboq_items' => [$data['item_code'] ?? null],
            'catalog_categories' => [mb_strtoupper(trim((string) ($data['code'] ?? ''))), trim((string) ($data['name'] ?? '')), Str::slug((string) (($data['slug'] ?? '') ?: ($data['name'] ?? '')))],
            'catalog_units' => [$data['code'] ?? null], 'clients' => [$data['gstin'] ?? null], 'users' => [$data['email'] ?? null], default => [],
        };
        return array_values(array_unique(array_filter(array_map(function ($value) use ($module): ?string {
            if (! is_string($value) || trim($value) === '') return null;
            return match ($module) {
                'catalog_units', 'clients' => mb_strtoupper(trim($value)), 'users' => mb_strtolower(trim($value)), default => trim($value),
            };
        }, $values))));
    }

    /** @return list<string> */
    private function validateImportRow(string $module, array $row, array $referenceSets = []): array
    {
        $rules = match ($module) {
            'mboq_items' => ['item_code' => ['nullable', 'string', 'max:80'], 'legacy_identifier' => ['nullable', 'string', 'max:180'], 'title' => ['required', 'string', 'max:240'], 'description' => ['nullable', 'string', 'max:10000'], 'category_slug' => ['nullable', 'string', 'max:140'], 'unit_code' => ['nullable', 'string', 'max:24'], 'internal_notes' => ['nullable', 'string', 'max:5000'], 'proposed_rate' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'max:99999999999999.99']],
            'catalog_categories' => ['code' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9_-]*$/'], 'name' => ['required', 'string', 'max:120'], 'slug' => ['nullable', 'string', 'max:140'], 'is_active' => ['nullable', 'boolean'], 'sort_order' => ['nullable', 'integer', 'min:0', 'max:4294967295']],
            'catalog_units' => ['code' => ['required', 'string', 'max:24'], 'label' => ['required', 'string', 'max:80'], 'is_active' => ['nullable', 'boolean']],
            'clients' => ['company_name' => ['required', 'string', 'max:180'], 'legacy_identifier' => ['nullable', 'string', 'max:180'], 'billing_address' => ['nullable', 'string', 'max:4000'], 'site_address' => ['nullable', 'string', 'max:4000'], 'gstin' => ['nullable', 'string', 'regex:/^[0-9A-Z]{15}$/'], 'internal_remarks' => ['nullable', 'string', 'max:5000'], 'contacts_json' => ['nullable', 'string', 'max:30000']],
            'users' => ['name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:254']],
            default => throw ValidationException::withMessages(['module' => 'This module does not support imports.']),
        };

        $validator = Validator::make($row, $rules);
        if ($validator->fails()) return $validator->errors()->all();

        if ($module === 'mboq_items') {
            if (filled($row['category_slug'] ?? null) && ! isset($referenceSets['category_slugs'][$row['category_slug']])) return ['The selected category is invalid or inactive.'];
            if (filled($row['unit_code'] ?? null) && ! isset($referenceSets['unit_codes'][$row['unit_code']])) return ['The selected billing unit is invalid or inactive.'];
        }

        if ($module === 'clients' && filled($row['contacts_json'] ?? null)) {
            $contacts = json_decode((string) $row['contacts_json'], true);
            if (! is_array($contacts) || ! array_is_list($contacts)) return ['contacts_json must be a JSON array of contacts.'];
            $validator = Validator::make(['contacts' => $contacts], ['contacts' => ['array', 'max:20'], 'contacts.*.name' => ['required', 'string', 'max:140'], 'contacts.*.email' => ['nullable', 'email', 'max:254'], 'contacts.*.phone' => ['nullable', 'string', 'max:40'], 'contacts.*.is_primary' => ['nullable', 'boolean'], 'contacts.*.notes' => ['nullable', 'string', 'max:2000']]);
            if ($validator->fails()) return [$validator->errors()->first()];
        }
        if ($module === 'catalog_categories' && Str::slug((string) (($row['slug'] ?? '') ?: ($row['name'] ?? ''))) === '') return ['The category name or slug must contain letters or numbers.'];

        return [];
    }

    private function normalizeImportRow(string $module, array $row): array
    {
        if ($module === 'catalog_units' && filled($row['code'] ?? null)) $row['code'] = mb_strtoupper(trim($row['code']));
        if ($module === 'clients' && filled($row['gstin'] ?? null)) $row['gstin'] = mb_strtoupper(trim($row['gstin']));
        if ($module === 'users' && filled($row['email'] ?? null)) $row['email'] = mb_strtolower(trim($row['email']));
        if ($module === 'catalog_categories' && filled($row['code'] ?? null)) $row['code'] = mb_strtoupper(trim($row['code']));
        if ($module === 'mboq_items' && filled($row['item_code'] ?? null)) $row['item_code'] = mb_strtoupper(trim($row['item_code']));
        if ($module === 'catalog_categories' && array_key_exists('is_active', $row)) $row['is_active'] = $this->normalizeBoolean($row['is_active']);
        if ($module === 'catalog_units' && array_key_exists('is_active', $row)) $row['is_active'] = $this->normalizeBoolean($row['is_active']);
        return $row;
    }

    private function normalizeBoolean(?string $value): ?string
    {
        if ($value === null || trim($value) === '') return null;
        $boolean = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        return $boolean === null ? $value : ($boolean ? '1' : '0');
    }

    /** @return array<string, mixed> */
    private function exportRecord(string $module, mixed $record): array
    {
        return match ($module) {
            'mboq_items' => ['id' => $record->id, 'item_code' => $record->item_code, 'legacy_identifier' => $record->legacy_identifier, 'title' => $record->title, 'description' => $record->description, 'category_slug' => $record->category?->slug, 'unit_code' => $record->unit?->code, 'historical_rate' => $record->historical_rate, 'reviewed_rate' => $record->approvedSellingRate(), 'approval_status' => $record->approval_status, 'rate_locked' => $record->rate_locked ? 'true' : 'false', 'internal_notes' => $record->internal_notes, 'created_at' => $record->created_at?->toIso8601String(), 'updated_at' => $record->updated_at?->toIso8601String()],
            'catalog_categories' => ['id' => $record->id, 'code' => $record->code, 'name' => $record->name, 'slug' => $record->slug, 'is_active' => $record->is_active ? 'true' : 'false', 'sort_order' => $record->sort_order, 'created_at' => $record->created_at?->toIso8601String(), 'updated_at' => $record->updated_at?->toIso8601String()],
            'catalog_units' => ['id' => $record->id, 'code' => $record->code, 'label' => $record->label, 'is_active' => $record->is_active ? 'true' : 'false', 'created_at' => $record->created_at?->toIso8601String(), 'updated_at' => $record->updated_at?->toIso8601String()],
            'clients' => ['id' => $record->id, 'company_name' => $record->company_name, 'legacy_identifier' => $record->legacy_identifier, 'billing_address' => $record->billing_address, 'site_address' => $record->site_address, 'gstin' => $record->gstin, 'internal_remarks' => $record->internal_remarks, 'is_active' => $record->is_active ? 'true' : 'false', 'contacts_json' => json_encode($record->contacts->map(fn ($contact): array => ['name' => $contact->name, 'email' => $contact->email, 'phone' => $contact->phone, 'is_primary' => (bool) $contact->is_primary, 'notes' => $contact->notes])->all(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), 'created_at' => $record->created_at?->toIso8601String(), 'updated_at' => $record->updated_at?->toIso8601String()],
            'users' => ['id' => $record->id, 'name' => $record->name, 'email' => $record->email, 'status' => $record->status, 'last_successful_login_at' => $record->last_successful_login_at?->toIso8601String(), 'created_at' => $record->created_at?->toIso8601String()],
            'saved_quotations' => $this->quotationRow($record),
            'purchase_orders' => $this->purchaseOrderRow($record),
            default => [],
        };
    }

    private function quotationQuery(User $user, array $filters): Builder
    {
        $query = QuotationRevision::query()->with(['family', 'client', 'lines.customValues.column'])->whereNotNull('committed_at');
        if (! $user->hasPermission('quotations.view_all')) $query->where('prepared_by', $user->id);
        if (in_array(($filters['status'] ?? 'all'), ['draft', 'submitted', 'approved', 'returned'], true)) $query->where('review_status', $filters['status']);
        return $query->orderBy('quotation_family_id')->orderBy('revision_number');
    }

    private function purchaseOrderQuery(User $user, array $filters): Builder
    {
        $query = PurchaseOrder::query()->with(['client', 'revision.family', 'amendments']);
        if (! $user->hasPermission('quotations.view_all')) {
            abort_unless($user->hasPermission('quotations.view_own'), 403);
            $query->whereHas('revision', fn (Builder $revision) => $revision->where('prepared_by', $user->id));
        }
        if (filled($filters['date_from'] ?? null)) $query->whereDate('received_date', '>=', $filters['date_from']);
        if (filled($filters['date_to'] ?? null)) $query->whereDate('received_date', '<=', $filters['date_to']);
        return $query->orderBy('received_date')->orderBy('id');
    }

    private function quotationRow(QuotationRevision $revision): array
    {
        $lines = $revision->lines->map(fn ($line): array => [
            'position' => $line->display_order, 'item_code' => $line->item_code, 'title' => $line->title,
            'description' => $line->description, 'category' => $line->category_name, 'unit' => $line->unit_name,
            'quantity' => (string) $line->quantity, 'rate' => (string) $line->selling_rate, 'amount' => (string) $line->amount,
            'custom_text' => $line->customValues->filter(fn ($value) => filled($value->text_value))
                ->mapWithKeys(fn ($value): array => [$value->column?->label ?? 'custom' => $value->text_value])->all(),
        ])->all();
        $snapshot = $revision->client_snapshot ?? [];
        return [
            'quotation_number' => $revision->family?->quotation_number, 'revision_number' => $revision->revision_number,
            'legacy_identifier' => $revision->legacy_identifier, 'client_id' => $revision->client_id,
            'client_name' => $snapshot['company_name'] ?? $revision->client?->company_name,
            'project_name' => $revision->project_name, 'location' => $revision->location, 'subject' => $revision->subject,
            'reference' => $revision->reference, 'quotation_date' => $revision->quotation_date?->format('Y-m-d'),
            'review_status' => $revision->review_status, 'commercial_status' => $revision->commercial_status,
            'terms' => $revision->terms, 'inclusions' => $revision->inclusions, 'exclusions' => $revision->exclusions,
            'subtotal' => (string) $revision->subtotal, 'tax_percent' => (string) $revision->tax_percent,
            'tax_amount' => (string) $revision->tax_amount, 'grand_total' => (string) $revision->grand_total,
            'has_unapproved_rates' => $revision->has_unapproved_rates ? 'true' : 'false',
            'line_items_json' => json_encode($lines, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
            'committed_at' => $revision->committed_at?->toIso8601String(),
        ];
    }

    private function purchaseOrderRow(PurchaseOrder $order): array
    {
        $snapshot = $order->commercial_snapshot ?? [];
        $client = $snapshot['client'] ?? [];
        $amendments = $order->amendments->map(fn ($amendment): array => [
            'amendment_number' => $amendment->amendment_number, 'reason' => $amendment->reason,
            'before' => $amendment->before_snapshot, 'after' => $amendment->after_snapshot,
        ])->all();
        return [
            'po_number' => $order->po_number, 'legacy_identifier' => $order->legacy_identifier,
            'received_date' => $order->received_date?->format('Y-m-d'), 'client_id' => $order->client_id,
            'client_name' => $client['company_name'] ?? $order->client?->company_name,
            'quotation_number' => $snapshot['quotation_number'] ?? $order->revision?->family?->quotation_number,
            'revision_number' => $order->revision?->revision_number, 'project_name' => $snapshot['project_name'] ?? null,
            'subject' => $snapshot['subject'] ?? null, 'subtotal' => $snapshot['subtotal'] ?? null,
            'tax_percent' => $snapshot['tax_percent'] ?? null, 'tax_amount' => $snapshot['tax_amount'] ?? null,
            'grand_total' => $snapshot['grand_total'] ?? null,
            'po_value' => $order->po_value, 'gst_percentage' => $order->gst_percentage,
            'gst_included' => $order->gst_included === null ? null : ($order->gst_included ? 'true' : 'false'),
            'po_subtotal' => $order->po_subtotal, 'po_gst_amount' => $order->po_gst_amount, 'po_total_value' => $order->po_total_value,
            'line_items_json' => json_encode($snapshot['lines'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
            'amendments_json' => json_encode($amendments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
            'attachment_present' => $order->customer_attachment_path ? 'true' : 'false', 'created_at' => $order->created_at?->toIso8601String(),
        ];
    }

    private function module(string $name, string $icon, string $description, string $viewPermission, ?string $importPermission, array $fields, array $importFields, ?string $sample): array
    {
        return compact('name', 'icon', 'description', 'viewPermission', 'importPermission', 'fields', 'importFields', 'sample') + ['view_permission' => $viewPermission, 'import_permission' => $importPermission];
    }

    private function field(string $label, bool $required = false, bool $exportDefault = false): array
    {
        return ['label' => $label, 'required' => $required, 'export_default' => true];
    }

    private function canViewModule(string $module, User $user): bool
    {
        if (in_array($module, ['catalog_categories', 'catalog_units'], true)) {
            return $user->hasPermission('mboq.catalog_reference.view') || $user->hasPermission('administration.system.manage');
        }

        return match ($module) {
            'users' => $user->hasPermission('administration.users.manage') || $user->hasPermission('administration.permissions.manage'),
            'saved_quotations' => $user->hasPermission('quotations.view_all') || $user->hasPermission('quotations.view_own'),
            'purchase_orders' => $user->hasPermission('purchase_orders.view') && ($user->hasPermission('quotations.view_all') || $user->hasPermission('quotations.view_own')),
            default => isset($this->basePermissions()[$module]) && $user->hasPermission($this->basePermissions()[$module]),
        };
    }

    /** @return array<string,string> */
    private function basePermissions(): array
    {
        return [
            'mboq_items' => 'mboq.items.view', 'catalog_categories' => 'mboq.catalog_reference.view',
            'catalog_units' => 'mboq.catalog_reference.view', 'clients' => 'clients.view',
            'users' => 'administration.users-or-permissions.manage', 'purchase_orders' => 'purchase_orders.view',
        ];
    }
}
