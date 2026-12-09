<?php

namespace App\Http\Controllers;

use App\Models\BillingUnit;
use App\Models\Client;
use App\Models\MboqCategory;
use App\Models\MboqItem;
use App\Models\User;
use App\Services\ClientDirectoryService;
use App\Services\CsvTransferService;
use App\Services\MboqCatalogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class CsvTransferController extends Controller
{
    private const ITEM_IMPORT_HEADERS = ['item_code', 'legacy_identifier', 'title', 'description', 'category_slug', 'unit_code', 'internal_notes'];
    private const CATEGORY_HEADERS = ['code', 'name', 'slug', 'is_active', 'sort_order'];
    private const UNIT_HEADERS = ['code', 'label', 'is_active'];
    private const CLIENT_HEADERS = ['company_name', 'legacy_identifier', 'billing_address', 'site_address', 'gstin', 'internal_remarks', 'contacts_json'];
    private const USER_HEADERS = ['name', 'email'];

    public function itemsExport(CsvTransferService $csv): Response
    {
        Gate::authorize('data.export');
        Gate::authorize('mboq.items.view');
        $withRates = auth()->user()->hasPermission('mboq.rates.view');
        $headers = ['id', 'item_code', 'legacy_identifier', 'title', 'description', 'category_slug', 'unit_code'];
        if ($withRates) array_push($headers, 'historical_rate', 'reviewed_rate', 'source_name', 'source_reference', 'approval_status', 'rate_locked');
        array_push($headers, 'internal_notes', 'created_at', 'updated_at');

        $rows = (static function () use ($withRates) {
            $items = MboqItem::query()->active()->with(['category', 'unit', ...($withRates ? ['source', 'latestApprovedRate'] : [])])->orderBy('id')->lazyById(500);
            foreach ($items as $item) {
                $row = [$item->id, $item->item_code, $item->legacy_identifier, $item->title, $item->description, $item->category?->slug, $item->unit?->code];
                if ($withRates) array_push($row, $item->historical_rate, $item->approvedSellingRate(), $item->source?->name, $item->source?->reference, $item->approval_status, $item->rate_locked ? 'true' : 'false');
                array_push($row, $item->internal_notes, $item->created_at?->toIso8601String(), $item->updated_at?->toIso8601String());
                yield $row;
            }
        })();

        return $csv->download('mboq-items.csv', $headers, $rows);
    }

    public function itemsSample(CsvTransferService $csv): Response
    {
        Gate::authorize('data.import');
        Gate::authorize('mboq.items.view');
        $headers = self::ITEM_IMPORT_HEADERS;
        $example = ['', 'LEGACY-001', 'Example catalog item', 'Replace this synthetic row with your item description', '', '', 'Imported rows remain pending rate approval'];
        if (auth()->user()->hasPermission('mboq.rates.edit')) {
            $headers[] = 'proposed_rate';
            $example[] = '1250.0000';
        }
        return $csv->download('mboq-items-sample.csv', $headers, [$example]);
    }

    public function itemsImport(Request $request, CsvTransferService $csv, MboqCatalogService $catalog): RedirectResponse
    {
        Gate::authorize('data.import');
        Gate::authorize('mboq.items.create');
        $headers = self::ITEM_IMPORT_HEADERS;
        $canProposeRate = auth()->user()->hasPermission('mboq.rates.edit');
        if ($canProposeRate) $headers[] = 'proposed_rate';
        $processedItemCodes = [];
        $summary = $this->runImport($request, $csv, $headers, function (array $row) use ($csv, $catalog, $canProposeRate, &$processedItemCodes): bool|string {
            if (filled($row['item_code'] ?? null)) $row['item_code'] = mb_strtoupper(trim($row['item_code']));
            if (filled($row['unit_code'] ?? null)) $row['unit_code'] = mb_strtoupper($row['unit_code']);
            $data = $csv->validateRow($row, [
                'item_code' => ['nullable', 'string', 'max:80'],
                'legacy_identifier' => ['nullable', 'string', 'max:180'],
                'title' => ['required', 'string', 'max:240'],
                'description' => ['nullable', 'string', 'max:10000'],
                'category_slug' => ['nullable', 'string', 'max:140', 'exists:mboq_categories,slug,is_active,1'],
                'unit_code' => ['nullable', 'string', 'max:24', 'exists:billing_units,code,is_active,1'],
                'internal_notes' => ['nullable', 'string', 'max:5000'],
                'proposed_rate' => ['nullable', 'numeric', 'min:0', 'decimal:0,4', 'max:99999999999999.9999'],
            ]);
            $sourceCode = filled($data['item_code'] ?? null) ? trim($data['item_code']) : null;
            if ($sourceCode !== null && isset($processedItemCodes[$sourceCode])) return false;
            $existing = $sourceCode !== null ? MboqItem::query()->with('latestApprovedRate')->where('item_code', $sourceCode)->first() : null;
            if ($sourceCode !== null && ! $existing) {
                throw ValidationException::withMessages(['item_code' => 'No existing MBOQ item matches this code. Leave the item code blank to create a new item.']);
            }
            if ($existing && ! auth()->user()?->hasPermission('mboq.items.update')) return false;
            $categoryId = filled($data['category_slug'] ?? null) ? MboqCategory::query()->where('slug', $data['category_slug'])->value('id') : $existing?->category_id;
            $unitId = filled($data['unit_code'] ?? null) ? BillingUnit::query()->where('code', mb_strtoupper($data['unit_code']))->value('id') : $existing?->unit_id;
            $attributes = ['title' => $data['title']];
            foreach (['legacy_identifier', 'description', 'internal_notes'] as $field) {
                if (! $existing || ($data[$field] ?? null) !== null) $attributes[$field] = $data[$field] ?? null;
            }
            if (! $existing || filled($data['category_slug'] ?? null)) $attributes['category_id'] = $categoryId;
            if (! $existing || filled($data['unit_code'] ?? null)) $attributes['unit_id'] = $unitId;
            $fieldsChanged = ! $existing || collect($attributes)->contains(fn ($value, $field) => (string) ($existing->getAttribute($field) ?? '') !== (string) ($value ?? ''));
            $proposedRate = filled($data['proposed_rate'] ?? null) ? $this->normalizeRate((string) $data['proposed_rate']) : null;
            $rateChanged = $canProposeRate && $proposedRate !== null
                && $this->normalizeRate((string) ($existing?->approvedSellingRate() ?? '')) !== $proposedRate
                && ! ($existing?->rates()->where('rate_type', 'reviewed')->where('review_status', 'pending')->get()->contains(fn ($history): bool => $this->normalizeRate((string) $history->new_rate) === $proposedRate) ?? false);
            if ($existing && ! $fieldsChanged && ! $rateChanged) return false;
            if ($existing?->rate_locked && $rateChanged) throw ValidationException::withMessages(['proposed_rate' => 'The item rate is manually locked. Unlock it before importing a rate change.']);
            DB::transaction(function () use ($catalog, $data, $categoryId, $unitId, $canProposeRate, $existing): void {
                $attributes = ['title' => $data['title']];
                foreach (['legacy_identifier', 'description', 'internal_notes'] as $field) {
                    if (! $existing || ($data[$field] ?? null) !== null) $attributes[$field] = $data[$field] ?? null;
                }
                if (! $existing || filled($data['category_slug'] ?? null)) $attributes['category_id'] = $categoryId;
                if (! $existing || filled($data['unit_code'] ?? null)) $attributes['unit_id'] = $unitId;
                $item = $existing && ! $this->itemAttributesChanged($existing, $attributes) ? $existing : $catalog->saveItem($attributes, $existing);
                $item->loadMissing('latestApprovedRate');
                if ($canProposeRate && filled($data['proposed_rate'] ?? null)) {
                    $rate = $this->normalizeRate((string) $data['proposed_rate']);
                    $sameAsReviewed = $this->normalizeRate((string) ($item->approvedSellingRate() ?? '')) === $rate;
                    $pendingExists = $item->rates()->where('rate_type', 'reviewed')->where('review_status', 'pending')->get()->contains(fn ($history): bool => $this->normalizeRate((string) $history->new_rate) === $rate);
                    if (! $sameAsReviewed && ! $pendingExists) $catalog->proposeReviewedRate($item, $rate, null, null, 'Rate proposed during MBOQ CSV import. Pending rate review.');
                }
            });
            if ($sourceCode !== null) $processedItemCodes[$sourceCode] = true;
            return $existing ? 'updated' : true;
        }, ['item_code']);
        return back()->with('csv_summary', $summary)->with('csv_module', 'mboq_items');
    }

    public function categoriesExport(CsvTransferService $csv): Response
    {
        Gate::authorize('data.export');
        Gate::authorize('administration.system.manage');
        $rows = MboqCategory::query()->orderBy('id')->get()->map(fn (MboqCategory $item): array => [$item->id, $item->code, $item->name, $item->slug, $item->is_active ? 'true' : 'false', $item->sort_order, $item->created_at?->toIso8601String(), $item->updated_at?->toIso8601String()]);
        return $csv->download('catalog-categories.csv', ['id', ...self::CATEGORY_HEADERS, 'created_at', 'updated_at'], $rows);
    }

    public function categoriesSample(): Response { Gate::authorize('data.import'); Gate::authorize('administration.system.manage'); return $this->sample('catalog-categories-sample.csv'); }

    public function categoriesImport(Request $request, CsvTransferService $csv): RedirectResponse
    {
        Gate::authorize('data.import');
        Gate::authorize('administration.system.manage');
        $summary = $this->runImport($request, $csv, self::CATEGORY_HEADERS, function (array $row) use ($csv): bool {
            $row['code'] = mb_strtoupper(trim((string) ($row['code'] ?? '')));
            $row['is_active'] = $this->normalizeCsvBoolean($row['is_active'] ?? null);
            $data = $csv->validateRow($row, ['code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9][A-Z0-9_-]*$/'], 'name' => ['required', 'string', 'max:120'], 'slug' => ['nullable', 'string', 'max:140'], 'is_active' => ['nullable', 'boolean'], 'sort_order' => ['nullable', 'integer', 'min:0', 'max:4294967295']]);
            $slug = Str::slug($data['slug'] ?: $data['name']);
            if ($slug === '') throw ValidationException::withMessages(['slug' => 'The category name or slug must contain letters or numbers.']);
            if (MboqCategory::query()->where('code', $data['code'])->orWhere('name', $data['name'])->orWhere('slug', $slug)->exists()) return false;
            DB::transaction(function () use ($data, $slug): void {
                $category = MboqCategory::query()->create(['code' => $data['code'], 'name' => trim($data['name']), 'slug' => $slug, 'is_active' => $this->csvBoolean($data['is_active'] ?? null, true), 'sort_order' => (int) ($data['sort_order'] ?? 0)]);
                if (class_exists(\App\Services\AuditLogger::class)) app(\App\Services\AuditLogger::class)->record('mboq.category.created', $category, [], ['code' => $category->code, 'name' => $category->name, 'slug' => $category->slug, 'imported' => true]);
            });
            return true;
        });
        return back()->with('csv_summary', $summary)->with('csv_module', 'catalog_categories');
    }

    public function unitsExport(CsvTransferService $csv): Response
    {
        Gate::authorize('data.export');
        Gate::authorize('administration.system.manage');
        $rows = BillingUnit::query()->orderBy('id')->get()->map(fn (BillingUnit $unit): array => [$unit->id, $unit->code, $unit->label, $unit->is_active ? 'true' : 'false', $unit->created_at?->toIso8601String(), $unit->updated_at?->toIso8601String()]);
        return $csv->download('billing-units.csv', ['id', ...self::UNIT_HEADERS, 'created_at', 'updated_at'], $rows);
    }

    public function unitsSample(): Response { Gate::authorize('data.import'); Gate::authorize('administration.system.manage'); return $this->sample('billing-units-sample.csv'); }

    public function unitsImport(Request $request, CsvTransferService $csv): RedirectResponse
    {
        Gate::authorize('data.import');
        Gate::authorize('administration.system.manage');
        $summary = $this->runImport($request, $csv, self::UNIT_HEADERS, function (array $row) use ($csv): bool {
            $row['is_active'] = $this->normalizeCsvBoolean($row['is_active'] ?? null);
            $data = $csv->validateRow($row, ['code' => ['required', 'string', 'max:24'], 'label' => ['required', 'string', 'max:80'], 'is_active' => ['nullable', 'boolean']]);
            $code = mb_strtoupper(trim($data['code']));
            if (BillingUnit::query()->where('code', $code)->exists()) return false;
            DB::transaction(function () use ($data, $code): void {
                $unit = BillingUnit::query()->create(['code' => $code, 'label' => trim($data['label']), 'is_active' => $this->csvBoolean($data['is_active'] ?? null, true)]);
                if (class_exists(\App\Services\AuditLogger::class)) app(\App\Services\AuditLogger::class)->record('mboq.billing_unit.created', $unit, [], ['code' => $unit->code, 'label' => $unit->label, 'imported' => true]);
            });
            return true;
        });
        return back()->with('csv_summary', $summary)->with('csv_module', 'catalog_units');
    }

    public function clientsExport(CsvTransferService $csv): Response
    {
        Gate::authorize('data.export');
        Gate::authorize('clients.view');
        $rows = (static function () {
            foreach (Client::query()->with('contacts')->orderBy('id')->lazyById(250) as $client) {
                $contacts = $client->contacts->map(fn ($contact): array => ['name' => $contact->name, 'email' => $contact->email, 'phone' => $contact->phone, 'is_primary' => (bool) $contact->is_primary, 'notes' => $contact->notes])->all();
                yield [$client->id, $client->company_name, $client->legacy_identifier, $client->billing_address, $client->site_address, $client->gstin, $client->internal_remarks, $client->is_active ? 'true' : 'false', json_encode($contacts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), $client->created_at?->toIso8601String(), $client->updated_at?->toIso8601String()];
            }
        })();
        return $csv->download('clients.csv', ['id', 'company_name', 'legacy_identifier', 'billing_address', 'site_address', 'gstin', 'internal_remarks', 'is_active', 'contacts_json', 'created_at', 'updated_at'], $rows);
    }

    public function clientsSample(): Response { Gate::authorize('data.import'); Gate::authorize('clients.view'); return $this->sample('clients-sample.csv'); }

    public function clientsImport(Request $request, CsvTransferService $csv, ClientDirectoryService $directory): RedirectResponse
    {
        Gate::authorize('data.import');
        Gate::authorize('clients.manage');
        $summary = $this->runImport($request, $csv, self::CLIENT_HEADERS, function (array $row) use ($csv, $directory): bool {
            if (filled($row['gstin'] ?? null)) $row['gstin'] = mb_strtoupper($row['gstin']);
            $data = $csv->validateRow($row, [
                'company_name' => ['required', 'string', 'max:180'], 'legacy_identifier' => ['nullable', 'string', 'max:180'],
                'billing_address' => ['nullable', 'string', 'max:4000'], 'site_address' => ['nullable', 'string', 'max:4000'],
                'gstin' => ['nullable', 'string', 'regex:/^[0-9A-Z]{15}$/'], 'internal_remarks' => ['nullable', 'string', 'max:5000'],
                'contacts_json' => ['nullable', 'string', 'max:30000'],
            ]);
            if (filled($data['gstin'] ?? null) && Client::withTrashed()->where('gstin', mb_strtoupper($data['gstin']))->exists()) return false;
            $contacts = [];
            if (filled($data['contacts_json'] ?? null)) {
                $decoded = json_decode($data['contacts_json'], true);
                if (! is_array($decoded) || ! array_is_list($decoded)) throw ValidationException::withMessages(['contacts_json' => 'contacts_json must be a JSON array of contacts.']);
                $contactValidator = Validator::make(['contacts' => $decoded], ['contacts' => ['array', 'max:20'], 'contacts.*.name' => ['required', 'string', 'max:140'], 'contacts.*.email' => ['nullable', 'email', 'max:254'], 'contacts.*.phone' => ['nullable', 'string', 'max:40'], 'contacts.*.is_primary' => ['nullable', 'boolean'], 'contacts.*.notes' => ['nullable', 'string', 'max:2000']]);
                if ($contactValidator->fails()) throw ValidationException::withMessages(['contacts_json' => $contactValidator->errors()->first()]);
                $contacts = array_map(static fn (array $contact): array => ['id' => null, 'name' => $contact['name'], 'email' => $contact['email'] ?? null, 'phone' => $contact['phone'] ?? null, 'is_primary' => (bool) ($contact['is_primary'] ?? false), 'notes' => $contact['notes'] ?? null], $decoded);
            }
            $directory->save(['company_name' => $data['company_name'], 'legacy_identifier' => $data['legacy_identifier'] ?? null, 'billing_address' => $data['billing_address'] ?? null, 'site_address' => $data['site_address'] ?? null, 'gstin' => filled($data['gstin'] ?? null) ? mb_strtoupper($data['gstin']) : null, 'internal_remarks' => $data['internal_remarks'] ?? null, 'is_active' => true], $contacts);
            return true;
        });
        return back()->with('csv_summary', $summary)->with('csv_module', 'clients');
    }

    public function usersExport(CsvTransferService $csv): Response
    {
        Gate::authorize('data.export');
        Gate::authorize('administration.users-or-permissions.manage');
        $rows = (static function () {
            foreach (User::query()->orderBy('id')->lazyById(250) as $user) {
                yield [$user->name, $user->email, $user->status, $user->last_successful_login_at?->toIso8601String(), $user->created_at?->toIso8601String()];
            }
        })();
        return $csv->download('users.csv', ['name', 'email', 'status', 'last_successful_login_at', 'created_at'], $rows);
    }

    public function usersSample(): Response { Gate::authorize('data.import'); Gate::authorize('administration.users-or-permissions.manage'); return $this->sample('users-sample.csv'); }

    public function usersImport(Request $request, CsvTransferService $csv): RedirectResponse
    {
        Gate::authorize('data.import');
        Gate::authorize('administration.users.manage');
        $summary = $this->runImport($request, $csv, self::USER_HEADERS, function (array $row) use ($csv): bool {
            $data = $csv->validateRow($row, ['name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:254']]);
            $email = mb_strtolower(trim($data['email']));
            if (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) return false;
            DB::transaction(function () use ($data, $email): void {
                $user = User::query()->create(['name' => trim($data['name']), 'email' => $email, 'password' => Str::random(64), 'status' => 'pending', 'local_admin' => false]);
                if (class_exists(\App\Services\AuditLogger::class)) app(\App\Services\AuditLogger::class)->record('admin.user.imported_pending', $user, [], ['email' => $user->email, 'status' => $user->status]);
            });
            return true;
        });
        return back()->with('csv_summary', $summary)->with('csv_module', 'users');
    }

    private function runImport(Request $request, CsvTransferService $csv, array $headers, callable $saveRow, array $optionalHeaders = []): array
    {
        $request->validate(['file' => ['required', 'file', 'max:10240']]);
        $file = $request->file('file');
        if (mb_strtolower($file->getClientOriginalExtension()) !== 'csv') throw ValidationException::withMessages(['file' => 'Upload a .csv file.']);
        return $csv->import($file, $headers, $saveRow, $optionalHeaders);
    }

    private function sample(string $filename): Response
    {
        $path = resource_path('csv-templates/'.$filename);
        abort_unless(is_file($path), 404);
        return response()->download($path, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function csvBoolean(mixed $value, bool $default): bool
    {
        if ($value === null || $value === '') return $default;
        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
    }

    private function normalizeCsvBoolean(?string $value): bool|string|null
    {
        if ($value === null || trim($value) === '') return null;
        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $value;
    }

    private function itemAttributesChanged(MboqItem $item, array $attributes): bool
    {
        foreach ($attributes as $key => $value) {
            if ((string) ($item->getAttribute($key) ?? '') !== (string) ($value ?? '')) return true;
        }
        return false;
    }

    private function normalizeRate(string $rate): string
    {
        if (! is_numeric($rate)) return '';
        [$whole, $fraction] = array_pad(explode('.', $rate, 2), 2, '');
        return ltrim($whole, '0') . '.' . str_pad(substr($fraction, 0, 4), 4, '0');
    }
}
