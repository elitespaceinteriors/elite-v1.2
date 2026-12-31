<?php

namespace App\Services;

use App\Exceptions\MeasurementConflictException;
use App\Models\PurchaseOrder;
use App\Models\RaBill;
use App\Models\RaBillItem;
use App\Models\RaBillingAmendment;
use App\Models\RaBillingItem;
use App\Models\RaBillingProfile;
use App\Models\RaMeasurement;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Measurements, NT items, quantity amendments and invoice particulars of a purchase order's RA bills. */
final class RaBillingService
{
    public const EXTRA_UNITS = ['SQM', 'SFT', 'RMT', 'RFT', 'NOS', 'LOT', 'CUM'];

    private const MEASUREMENT_RULES = [
        'location' => ['nullable', 'string', 'max:240'],
        'count' => ['nullable', 'numeric', 'between:-999999,999999', 'decimal:0,4'],
        'length' => ['nullable', 'numeric', 'between:0,99999', 'decimal:0,6'],
        'width' => ['nullable', 'numeric', 'between:0,99999', 'decimal:0,6'],
        'height' => ['nullable', 'numeric', 'between:0,99999', 'decimal:0,6'],
        'basis' => ['in:auto,width,height'],
    ];

    public function __construct(
        private readonly QuotationAccessService $access,
        private readonly RaBillingCalculator $calculator,
    ) {}

    /** Create the billing items and invoice particulars once per PO. Safe to call repeatedly. */
    public function prepare(PurchaseOrder $purchaseOrder): void
    {
        if (RaBillingProfile::query()->where('purchase_order_id', $purchaseOrder->id)->exists()) return;

        DB::transaction(function () use ($purchaseOrder): void {
            $po = PurchaseOrder::query()->with(['client.contacts', 'revision'])->lockForUpdate()->findOrFail($purchaseOrder->id);
            if (RaBillingProfile::query()->where('purchase_order_id', $po->id)->exists()) return;
            $snapshot = is_array($po->commercial_snapshot) ? $po->commercial_snapshot : [];
            // Snapshot lines pair with the accepted quotation lines by order, for traceability and category headings.
            $quotationLines = $po->revision->lines()->orderBy('display_order')->get()->values();
            $sections = [];
            $poLines = $this->purchaseOrderLines($po);
            foreach (array_values($snapshot['lines'] ?? []) as $index => $line) {
                $source = $quotationLines[$index] ?? null;
                $section = (string) ($source?->category_name ?: 'Uncategorized');
                $sections[$section] ??= ['no' => count($sections) + 1, 'count' => 0];
                $sections[$section]['count']++;
                $billable = $poLines[$index];
                $uom = RaBillingCalculator::unit($billable['unit']);
                RaBillingItem::query()->create([
                    'purchase_order_id' => $po->id, 'quotation_line_id' => $source?->id, 'mboq_item_id' => $source?->mboq_item_id,
                    'display_order' => $index + 1, 'item_no' => $sections[$section]['no'].'.'.$sections[$section]['count'],
                    'section' => mb_substr($section, 0, 160), 'item_code' => $line['item_code'] ?? null,
                    'title' => mb_substr((string) (($line['title'] ?? null) ?: 'Item '.($index + 1)), 0, 240),
                    'description' => $line['description'] ?? null, 'uom' => $uom, 'mode' => RaBillingCalculator::mode($uom),
                    'approved_quantity' => $billable['quantity'], 'rate' => $billable['rate'],
                ]);
            }

            $contact = $po->client?->contacts->sortByDesc('is_primary')->first();
            $settings = app(SettingsService::class);
            RaBillingProfile::query()->create([
                'purchase_order_id' => $po->id,
                'project' => ($snapshot['project_name'] ?? null) ?: $po->revision->project_name,
                'bill_to' => $po->client?->company_name, 'client_gstin' => $po->client?->gstin,
                'client_address' => mb_substr((string) $po->client?->billing_address, 0, 1000) ?: null,
                'client_contact' => $contact?->phone ?: $contact?->email,
                'supplier_address' => mb_substr((string) $settings->get('company.address'), 0, 1000) ?: null,
                'supplier_gstin' => mb_substr((string) $settings->get('company.gstin'), 0, 15) ?: null,
                'supplier_contact' => $settings->get('company.phone') ?: $settings->get('company.email') ?: null,
            ]);

            // Bills drafted before measurement billing keep their frozen lines, now linked to the billing items.
            $itemIds = RaBillingItem::query()->where('purchase_order_id', $po->id)->pluck('id', 'display_order');
            foreach (RaBill::query()->where('purchase_order_id', $po->id)->with('items')->get() as $bill) {
                foreach ($bill->items->whereNull('ra_billing_item_id') as $row) {
                    $row->update(['ra_billing_item_id' => $itemIds[$row->display_order] ?? null]);
                }
                $bill->update([
                    'invoice_number' => $bill->invoice_number ?: $bill->ra_number,
                    'invoice_date' => $bill->invoice_date ?: $bill->created_at->toDateString(),
                ]);
            }
        });
    }

    /**
     * Billable unit, quantity and rate of each PO line: the reconciled customer PO entries when every line has them,
     * otherwise the accepted quotation's figures (POs approved before line entry existed). Rates never include GST,
     * because the RA bill adds it.
     *
     * @return list<array{unit: ?string, quantity: string, rate: string}>
     */
    private function purchaseOrderLines(PurchaseOrder $po): array
    {
        $useEntries = app(PurchaseOrderService::class)->lineReconciliationValueState($po)['complete'];
        $divisor = $useEntries && $po->gst_included
            ? BigDecimal::of((string) ($po->gst_percentage ?? '0'))->plus('100')
            : BigDecimal::of('100');
        $entries = array_values($po->line_reconciliation ?? []);
        $lines = [];
        foreach (array_values($po->commercial_snapshot['lines'] ?? []) as $index => $line) {
            $lines[] = $useEntries ? [
                'unit' => $entries[$index]['unit'],
                'quantity' => (string) $entries[$index]['quantity'],
                'rate' => (string) BigDecimal::of((string) $entries[$index]['rate'])->multipliedBy('100')->dividedBy($divisor, 4, RoundingMode::HalfUp),
            ] : [
                'unit' => $line['unit'] ?? null,
                'quantity' => (string) ($line['quantity'] ?? '0'),
                'rate' => (string) ($line['selling_rate'] ?? '0'),
            ];
        }

        return $lines;
    }

    /**
     * Bring billing items created from the quotation's figures in line with the PO entries, and refresh the drafts.
     * A PO with a submitted bill is left alone, because its items are part of that frozen bill.
     */
    public function syncItemsWithPurchaseOrder(PurchaseOrder $purchaseOrder): bool
    {
        return DB::transaction(function () use ($purchaseOrder): bool {
            $po = PurchaseOrder::query()->lockForUpdate()->findOrFail($purchaseOrder->id);
            if (RaBill::query()->where('purchase_order_id', $po->id)->where('status', '!=', 'draft')->exists()) return false;

            $lines = $this->purchaseOrderLines($po);
            $before = $after = [];
            foreach (RaBillingItem::query()->where('purchase_order_id', $po->id)->where('is_extra', false)->orderBy('display_order')->get() as $item) {
                $line = $lines[$item->display_order - 1] ?? null;
                if ($line === null) continue;
                $uom = RaBillingCalculator::unit($line['unit']);
                $old = $item->only(['uom', 'approved_quantity', 'rate']);
                $item->fill(['uom' => $uom, 'mode' => RaBillingCalculator::mode($uom), 'approved_quantity' => $line['quantity'], 'rate' => $line['rate']]);
                if (! $item->isDirty()) continue;
                $item->save();
                $before[$item->id] = $old;
                $after[$item->id] = $item->only(['uom', 'approved_quantity', 'rate']);
                foreach (RaBillItem::query()->where('ra_billing_item_id', $item->id)->get() as $row) {
                    $row->update(['source_snapshot' => array_replace($row->source_snapshot ?? [], $this->itemFigures($item))]);
                }
            }
            if ($after === []) return false;

            $this->recalculate($po);
            app(AuditLogger::class)->record('ra_billing.items_synced_with_po', $po, ['items' => $before], ['items' => $after]);

            return true;
        });
    }

    /** @return array{unit: string, approved_qty: string, rate: string, amount: string} */
    private function itemFigures(RaBillingItem $item): array
    {
        return [
            'unit' => $item->uom, 'approved_qty' => (string) $item->approved_quantity, 'rate' => (string) $item->rate,
            'amount' => (string) BigDecimal::of($item->approved_quantity)->multipliedBy($item->rate)->toScale(2, RoundingMode::HalfUp),
        ];
    }

    /** @return array<string, mixed> everything needed to show or print the bills of one PO */
    public function context(PurchaseOrder $purchaseOrder): array
    {
        $items = RaBillingItem::query()->where('purchase_order_id', $purchaseOrder->id)->orderBy('is_extra')->orderBy('display_order')->get();
        $bills = RaBill::query()->where('purchase_order_id', $purchaseOrder->id)->orderBy('sequence')->get();
        $measurements = RaMeasurement::query()->whereIn('ra_bill_id', $bills->modelKeys())->orderBy('position')->orderBy('id')->get();
        $amendments = RaBillingAmendment::query()->with(['item', 'raBill'])->where('purchase_order_id', $purchaseOrder->id)->orderBy('id')->get();

        return [
            'purchaseOrder' => $purchaseOrder,
            'profile' => RaBillingProfile::query()->where('purchase_order_id', $purchaseOrder->id)->firstOrFail(),
            'items' => $items, 'bills' => $bills, 'measurements' => $measurements, 'amendments' => $amendments,
            'figures' => $this->calculator->calculate($items, $bills, $measurements, $amendments),
            'particulars' => $particulars = $this->particulars($purchaseOrder),
            'taxPercent' => $particulars['tax_percent'],
        ];
    }

    /**
     * Everything printed on an invoice that is not held on the bill itself.
     *
     * @return array<string, mixed>
     */
    public function particulars(PurchaseOrder $purchaseOrder): array
    {
        $profile = RaBillingProfile::query()->where('purchase_order_id', $purchaseOrder->id)->firstOrFail();

        return [
            'profile' => $profile->only(RaBillingProfile::FIELDS),
            'po_number' => $purchaseOrder->po_number,
            'po_date' => $purchaseOrder->received_date->toDateString(),
            // POs recorded before GST was captured use the reference invoice's 18%.
            'tax_percent' => (string) ($purchaseOrder->gst_percentage ?? '18'),
            'company' => app(SettingsService::class)->get('company.name') ?: 'Elite Space Interiors',
        ];
    }

    /** @return array{claim: string, cumulative: string, excess: string, lines: int} totals of one bill, before GST */
    public function summary(array $context, RaBill $bill): array
    {
        $claim = $cumulative = $excess = BigDecimal::zero();
        foreach ($context['items'] as $item) {
            $figure = $context['figures'][$item->id][$bill->id];
            $claim = $claim->plus($figure['amount']);
            $cumulative = $cumulative->plus($figure['cumulative_amount']);
            $excess = $excess->plus(BigDecimal::of($figure['pending'])->multipliedBy($item->rate));
        }

        return ['claim' => (string) $claim, 'cumulative' => (string) $cumulative, 'excess' => (string) $excess,
            'lines' => $context['measurements']->where('ra_bill_id', $bill->id)->filter(fn ($line): bool => trim($line->location) !== '')->count()];
    }

    /** Refresh the stored claims of every draft bill. Submitted bills are never rewritten. */
    public function recalculate(PurchaseOrder $purchaseOrder): void
    {
        $context = $this->context($purchaseOrder);
        $sourceRevision = $purchaseOrder->commercial_snapshot['quotation_number'] ?? null;
        foreach ($context['bills']->where('status', 'draft') as $bill) {
            $rows = $bill->items()->get()->keyBy('ra_billing_item_id');
            $subtotal = BigDecimal::zero()->toScale(2);
            foreach ($context['items'] as $item) {
                $figure = $context['figures'][$item->id][$bill->id];
                $subtotal = $subtotal->plus($figure['amount']);
                $values = ['this_bill_quantity' => $figure['claim'], 'this_bill_amount' => $figure['amount']];
                if (isset($rows[$item->id])) {
                    $rows[$item->id]->update($values);
                    continue;
                }
                $bill->items()->create($values + [
                    'ra_billing_item_id' => $item->id, 'quotation_line_id' => $item->quotation_line_id, 'mboq_item_id' => $item->mboq_item_id,
                    'display_order' => $item->display_order,
                    'source_snapshot' => [
                        'item_code' => $item->item_code, 'title' => $item->title, 'description' => $item->description,
                        'source_revision' => $item->is_extra ? null : $sourceRevision,
                    ] + $this->itemFigures($item),
                ]);
            }
            $tax = $this->calculator->tax((string) $subtotal, $context['taxPercent'], $bill->gst_type === 'igst');
            $bill->forceFill([
                'subtotal' => $tax['amount'], 'tax_amount' => $tax['tax'], 'total' => $tax['total'],
                'lock_version' => (int) $bill->lock_version + 1,
            ])->save();
        }
    }

    public function assertMayView(User $user, RaBill $bill): void
    {
        if (! $user->hasPermission('invoices.view')) throw new AuthorizationException('You may not view RA bills.');
        $this->access->assertMayView($user, $bill->revision()->firstOrFail());
    }

    public function mayEdit(User $user, RaBill $bill): bool
    {
        return $bill->status === 'draft' && ($user->hasPermission('invoices.edit_all')
            || ($user->hasPermission('invoices.edit') && (int) $bill->created_by === (int) $user->id));
    }

    public function addMeasurement(User $user, RaBill $bill, int $itemId): RaMeasurement
    {
        return $this->change($user, $bill, function (RaBill $bill) use ($user, $itemId): RaMeasurement {
            $item = $this->item($bill, $itemId);
            $position = (int) RaMeasurement::query()->where('ra_bill_id', $bill->id)->where('ra_billing_item_id', $item->id)->max('position') + 1;

            return RaMeasurement::query()->create([
                'ra_bill_id' => $bill->id, 'ra_billing_item_id' => $item->id, 'position' => $position,
                'count' => $item->mode === 'count' ? '0' : '1', 'created_by' => $user->id,
            ]);
        });
    }

    /** Update one field of a measurement line. Dimensions arrive in metres and are stored in millimetres. */
    public function updateMeasurement(User $user, RaBill $bill, int $lineId, string $field, mixed $value): void
    {
        abort_unless(in_array($field, ['location', 'count', 'length', 'width', 'height', 'basis'], true), 422);
        $value = is_string($value) ? trim($value) : $value;
        Validator::make([$field => $value], [$field => self::MEASUREMENT_RULES[$field]])->validate();

        $this->change($user, $bill, function (RaBill $bill) use ($lineId, $field, $value): void {
            $line = RaMeasurement::query()->where('ra_bill_id', $bill->id)->findOrFail($lineId);
            if (in_array($field, ['location', 'basis'], true)) {
                $line->update([$field => (string) $value]);

                return;
            }
            $number = $this->decimal($value);
            if ($field === 'count') {
                $line->update(['count' => (string) $number]);

                return;
            }
            $values = [$field.'_mm' => (string) $number->multipliedBy('1000')];
            // Typing a width or height hands the choice of area basis back to the filled dimension.
            if ($field !== 'length' && $number->isPositive()) $values['basis'] = 'auto';
            $line->update($values);
        });
    }

    /**
     * Save a whole measurement line from a phone. The phone chooses the line's UUID, so sending it twice is harmless.
     * $baseRevision is the revision the phone last saw, or null for a new line.
     *
     * @param array<string, mixed> $input location, count, length, width, height (metres) and basis
     */
    public function saveMeasurement(User $user, RaBill $bill, int $itemId, string $uuid, array $input, ?int $baseRevision): RaMeasurement
    {
        $input = array_map(fn ($value) => is_string($value) ? trim($value) : $value, array_intersect_key($input, self::MEASUREMENT_RULES));
        Validator::make($input, self::MEASUREMENT_RULES)->validate();
        $values = ['location' => (string) ($input['location'] ?? ''), 'count' => (string) $this->decimal($input['count'] ?? null)->toScale(4), 'basis' => $input['basis'] ?? 'auto'];
        foreach (['length', 'width', 'height'] as $field) {
            $values[$field.'_mm'] = (string) $this->decimal($input[$field] ?? null)->multipliedBy('1000')->toScale(4, RoundingMode::HalfUp);
        }

        return $this->change($user, $bill, function (RaBill $bill) use ($user, $itemId, $uuid, $values, $baseRevision): RaMeasurement {
            $item = $this->item($bill, $itemId);
            $line = RaMeasurement::query()->where('uuid', $uuid)->first();
            if ($line === null) {
                if ($baseRevision !== null) throw new MeasurementConflictException(null);
                $position = (int) RaMeasurement::query()->where('ra_bill_id', $bill->id)->where('ra_billing_item_id', $item->id)->max('position') + 1;

                return RaMeasurement::query()->create($values + ['uuid' => $uuid, 'ra_bill_id' => $bill->id, 'ra_billing_item_id' => $item->id, 'position' => $position, 'created_by' => $user->id]);
            }
            if ((int) $line->ra_bill_id !== (int) $bill->id || (int) $line->ra_billing_item_id !== (int) $item->id) {
                throw ValidationException::withMessages(['line' => 'This measurement line belongs to another item.']);
            }
            // A repeated send of values that are already stored is a success, whatever revision it was based on.
            if ($line->only(array_keys($values)) === $values) return $line;
            if ($baseRevision !== (int) $line->revision) throw new MeasurementConflictException($line);
            $line->update($values);

            return $line;
        });
    }

    /** Delete a line by its UUID. Deleting it again succeeds. */
    public function deleteMeasurementByUuid(User $user, RaBill $bill, string $uuid, int $baseRevision): void
    {
        DB::transaction(function () use ($user, $bill, $uuid, $baseRevision): void {
            PurchaseOrder::query()->lockForUpdate()->findOrFail($bill->purchase_order_id);
            $line = RaMeasurement::query()->where('ra_bill_id', $bill->id)->where('uuid', $uuid)->first();
            if ($line === null) {
                $this->change($user, $bill, fn (): bool => true);

                return;
            }
            if ((int) $line->revision !== $baseRevision) throw new MeasurementConflictException($line);
            $this->deleteMeasurement($user, $bill, $line->id);
        });
    }

    /** @return array<string, mixed> the deleted values, for undo */
    public function deleteMeasurement(User $user, RaBill $bill, int $lineId): array
    {
        return $this->change($user, $bill, function (RaBill $bill) use ($lineId): array {
            $line = RaMeasurement::query()->where('ra_bill_id', $bill->id)->findOrFail($lineId);
            $values = $line->only(['ra_billing_item_id', 'position', 'location', 'count', 'length_mm', 'width_mm', 'height_mm', 'basis']);
            $line->delete();
            $this->audit('ra_bill.measurement_deleted', $bill, $values, []);

            return $values;
        });
    }

    /** @param array<string, mixed> $values as returned by deleteMeasurement() */
    public function restoreMeasurement(User $user, RaBill $bill, array $values): void
    {
        $this->change($user, $bill, function (RaBill $bill) use ($user, $values): void {
            $this->item($bill, (int) $values['ra_billing_item_id']);
            RaMeasurement::query()->create($values + ['ra_bill_id' => $bill->id, 'created_by' => $user->id]);
        });
    }

    /** NT items start with no approved quantity, so nothing is claimable until an amendment is recorded. */
    public function addExtraItem(User $user, RaBill $bill, array $input): RaBillingItem
    {
        $data = Validator::make($input, [
            'title' => ['required', 'string', 'max:240'],
            'uom' => ['required', Rule::in(self::EXTRA_UNITS)],
            'rate' => ['required', 'numeric', 'between:0,9999999999', 'decimal:0,2'],
            'reference' => ['nullable', 'string', 'max:240'],
        ], [], ['title' => 'description', 'uom' => 'UOM'])->validate();

        return $this->change($user, $bill, function (RaBill $bill) use ($user, $data): RaBillingItem {
            $items = RaBillingItem::query()->where('purchase_order_id', $bill->purchase_order_id);
            $item = RaBillingItem::query()->create([
                'purchase_order_id' => $bill->purchase_order_id, 'display_order' => (int) (clone $items)->max('display_order') + 1,
                'item_no' => 'NT'.((clone $items)->where('is_extra', true)->count() + 1), 'is_extra' => true, 'section' => 'NT Items',
                'title' => $data['title'], 'description' => $data['title'], 'uom' => $data['uom'], 'mode' => RaBillingCalculator::mode($data['uom']),
                'approved_quantity' => '0', 'rate' => (string) $data['rate'], 'reference' => $data['reference'] ?? null, 'created_by' => $user->id,
            ]);
            $this->audit('ra_bill.extra_item_added', $bill, [], $item->only(['item_no', 'title', 'uom', 'rate', 'reference']));

            return $item;
        });
    }

    /** Raise the claimable limit of an item from a draft bill onwards. The PO record itself is not changed. */
    public function recordAmendment(User $user, RaBill $bill, array $input): RaBillingAmendment
    {
        if (! $user->hasPermission('purchase_orders.amend')) throw new AuthorizationException('You may not record purchase order amendments.');
        $data = Validator::make($input, [
            'item_id' => ['required', 'integer'], 'ra_bill_id' => ['required', 'integer'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:9999999999', 'decimal:0,4'],
            'reference' => ['required', 'string', 'max:160'],
        ], [], ['item_id' => 'BOQ item', 'ra_bill_id' => 'effective bill', 'quantity' => 'additional approved quantity', 'reference' => 'amendment document number'])->validate();

        return $this->transaction($user, $bill, function (RaBill $bill) use ($user, $data): RaBillingAmendment {
            $item = $this->item($bill, (int) $data['item_id']);
            $effective = RaBill::query()->where('purchase_order_id', $bill->purchase_order_id)->find($data['ra_bill_id']);
            if ($effective?->status !== 'draft') {
                throw ValidationException::withMessages(['ra_bill_id' => 'Choose a draft RA bill. Submitted bills cannot change.']);
            }
            $amendment = RaBillingAmendment::query()->create([
                'purchase_order_id' => $bill->purchase_order_id, 'ra_billing_item_id' => $item->id, 'ra_bill_id' => $effective->id,
                'quantity' => (string) $data['quantity'], 'reference' => $data['reference'], 'recorded_by' => $user->id,
            ]);
            $this->audit('ra_bill.quantity_amended', $effective, [], ['item' => $item->item_no, 'quantity' => $amendment->quantity, 'reference' => $amendment->reference]);

            return $amendment;
        });
    }

    /** GST type implied by the state codes of both GSTINs, or null while either is missing or incomplete. */
    public static function gstTypeFor(?string $clientGstin, ?string $supplierGstin): ?string
    {
        $states = [];
        foreach ([$clientGstin, $supplierGstin] as $gstin) {
            if (! preg_match('/^(\d{2})[0-9A-Z]{13}$/i', trim((string) $gstin), $match)) return null;
            $states[] = $match[1];
        }

        return $states[0] === $states[1] ? 'cgst_sgst' : 'igst';
    }

    public function updateDetails(User $user, RaBill $bill, array $input): void
    {
        $data = Validator::make($input, [
            'project' => ['nullable', 'string', 'max:240'], 'bill_to' => ['required', 'string', 'max:240'],
            'client_gstin' => ['nullable', 'string', 'regex:/^[0-9A-Z]{15}$/i'], 'client_address' => ['nullable', 'string', 'max:1000'],
            'client_contact' => ['nullable', 'string', 'max:240'], 'vendor_code' => ['nullable', 'string', 'max:80'],
            'supplier_address' => ['nullable', 'string', 'max:1000'], 'supplier_gstin' => ['nullable', 'string', 'regex:/^[0-9A-Z]{15}$/i'],
            'supplier_contact' => ['nullable', 'string', 'max:240'], 'bank_name' => ['nullable', 'string', 'max:160'],
            'bank_account' => ['nullable', 'string', 'max:40'], 'bank_ifsc' => ['nullable', 'string', 'max:20'],
            'invoice_number' => ['required', 'string', 'max:64', Rule::unique('ra_bills', 'invoice_number')->ignore($bill->id)],
            'invoice_date' => ['required', 'date_format:Y-m-d'], 'gst_type' => ['sometimes', Rule::in(['cgst_sgst', 'igst'])],
        ], ['regex' => 'Enter a 15-character GSTIN.'], ['client_gstin' => 'client GSTIN', 'supplier_gstin' => 'supplier GSTIN'])->validate();

        $this->change($user, $bill, function (RaBill $bill) use ($data): void {
            $profile = RaBillingProfile::query()->where('purchase_order_id', $bill->purchase_order_id)->firstOrFail();
            $values = array_map(fn ($value) => filled($value) ? trim((string) $value) : null, array_intersect_key($data, array_flip(RaBillingProfile::FIELDS)));
            foreach (['client_gstin', 'supplier_gstin', 'bank_ifsc'] as $key) if (isset($values[$key])) $values[$key] = mb_strtoupper($values[$key]);
            $before = self::gstTypeFor($profile->client_gstin, $profile->supplier_gstin);
            $profile->update($values);
            $derived = self::gstTypeFor($profile->client_gstin, $profile->supplier_gstin);
            // The GSTINs are shared by the PO's bills, so a changed state relation also moves its other drafts.
            if ($derived !== null && $derived !== $before) {
                RaBill::query()->where('purchase_order_id', $bill->purchase_order_id)->where('status', 'draft')->update(['gst_type' => $derived]);
                $bill->refresh();
            }
            $bill->update(['invoice_number' => trim($data['invoice_number']), 'invoice_date' => $data['invoice_date'], 'gst_type' => $data['gst_type'] ?? $bill->gst_type]);
            // Bank and tax identifiers stay out of the audit payload; only the changed field names are recorded.
            $this->audit('ra_bill.details_updated', $bill, [], ['fields' => array_keys($profile->getChanges()), 'invoice_number' => $bill->invoice_number, 'gst_type' => $bill->gst_type]);
        });
    }

    private function change(User $user, RaBill $bill, callable $callback): mixed
    {
        return $this->transaction($user, $bill, function (RaBill $locked) use ($user, $callback): mixed {
            if ($locked->status !== 'draft') throw ValidationException::withMessages(['status' => 'Only a draft RA bill can be edited.']);
            if (! $this->mayEdit($user, $locked)) throw new AuthorizationException('You may not edit this RA bill.');

            return $callback($locked);
        });
    }

    /** Serialise all billing writes of a PO on its row lock, then refresh the draft claims. */
    private function transaction(User $user, RaBill $bill, callable $callback): mixed
    {
        abort_unless(app(ModuleConfigurationService::class)->isEnabled('invoices'), 404);
        $this->assertMayView($user, $bill);

        return DB::transaction(function () use ($bill, $callback): mixed {
            $po = PurchaseOrder::query()->lockForUpdate()->findOrFail($bill->purchase_order_id);
            $result = $callback(RaBill::query()->lockForUpdate()->findOrFail($bill->id));
            $this->recalculate($po);

            return $result;
        });
    }

    private function item(RaBill $bill, int $itemId): RaBillingItem
    {
        return RaBillingItem::query()->where('purchase_order_id', $bill->purchase_order_id)->findOrFail($itemId);
    }

    private function decimal(mixed $value): BigDecimal
    {
        try {
            return BigDecimal::of(blank($value) ? '0' : (string) $value);
        } catch (MathException) {
            throw ValidationException::withMessages(['line' => 'Enter a valid number.']);
        }
    }

    private function audit(string $action, RaBill $bill, array $before, array $after): void
    {
        app(AuditLogger::class)->record($action, $bill, $before, $after);
    }
}
