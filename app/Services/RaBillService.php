<?php

namespace App\Services;

use App\Models\PurchaseOrder;
use App\Models\RaBill;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

final class RaBillService
{
    public function __construct(
        private readonly QuotationAccessService $access,
        private readonly RaBillNumberingService $numbering,
    ) {}

    /**
     * Draft a running-account bill from an APPROVED purchase order, freezing each billable line
     * from the PO's commercial snapshot. Billing never writes PO/quotation data.
     */
    public function createDraftFromPurchaseOrder(User $user, PurchaseOrder $purchaseOrder): RaBill
    {
        abort_unless(app(ModuleConfigurationService::class)->isEnabled('invoices'), 404);
        if (! $user->hasPermission('invoices.create')) {
            throw new AuthorizationException('You may not create RA bills.');
        }

        return DB::transaction(function () use ($user, $purchaseOrder): RaBill {
            $po = PurchaseOrder::query()->lockForUpdate()->findOrFail($purchaseOrder->id);
            $revision = $po->revision()->firstOrFail();
            $this->access->assertMayView($user, $revision);

            if ($po->status !== 'approved') {
                throw ValidationException::withMessages(['purchase_order' => 'A running-account bill can only be raised against an approved purchase order.']);
            }

            $snapshot = is_array($po->commercial_snapshot) ? $po->commercial_snapshot : [];
            $snapshotLines = is_array($snapshot['lines'] ?? null) ? $snapshot['lines'] : [];
            if ($snapshotLines === []) {
                throw ValidationException::withMessages(['purchase_order' => 'This purchase order has no billable lines.']);
            }

            // Pair the immutable PO snapshot lines with the live quotation lines (same display order)
            // purely to carry the stable quotation_line_id / mboq_item_id for traceability.
            $quotationLines = $revision->lines()->orderBy('display_order')->get()->values();
            $sourceRevision = $snapshot['quotation_number'] ?? null;

            $number = $this->numbering->allocate();
            $sequence = (int) RaBill::query()->where('purchase_order_id', $po->id)->max('sequence') + 1;

            $raBill = RaBill::query()->create([
                'client_id' => $po->client_id,
                'purchase_order_id' => $po->id,
                'quotation_revision_id' => $revision->id,
                'ra_number' => $number['ra_number'],
                'normalized_ra_number' => $number['normalized_ra_number'],
                'sequence' => $sequence,
                'status' => 'draft',
                'project_name' => $snapshot['project_name'] ?? $revision->project_name,
                'location' => $snapshot['location'] ?? $revision->location,
                'created_by' => $user->id,
                'lock_version' => 1,
            ]);

            foreach ($snapshotLines as $index => $line) {
                $match = $quotationLines[$index] ?? null;
                $raBill->items()->create([
                    'quotation_line_id' => $match?->id,
                    'mboq_item_id' => $match?->mboq_item_id,
                    'display_order' => $index + 1,
                    'source_snapshot' => [
                        'item_code' => $line['item_code'] ?? null,
                        'title' => $line['title'] ?? null,
                        'description' => $line['description'] ?? null,
                        'unit' => $line['unit'] ?? null,
                        'approved_qty' => (string) ($line['quantity'] ?? '0'),
                        'rate' => (string) ($line['selling_rate'] ?? '0'),
                        'amount' => (string) ($line['amount'] ?? '0'),
                        'source_revision' => $sourceRevision,
                    ],
                ]);
            }

            $this->recordStatus($raBill, null, 'draft', $user, 'RA bill drafted from approved purchase order.');
            $this->audit('ra_bill.drafted', $raBill, [], ['ra_number' => $raBill->ra_number, 'purchase_order_id' => $po->id, 'sequence' => $raBill->sequence]);

            return $raBill->refresh()->load('items');
        });
    }

    /**
     * Save the "this bill" quantities for a draft RA bill. Amounts are recomputed decimal-safely
     * from the frozen snapshot rate. Tax is applied in a later phase (not invented here).
     *
     * @param array<int|string, array{this_bill_quantity?: mixed}> $entries keyed by ra_bill_item id
     */
    public function updateItems(User $user, RaBill $raBill, int $lockVersion, array $entries): RaBill
    {
        abort_unless(app(ModuleConfigurationService::class)->isEnabled('invoices'), 404);
        $this->assertMayEdit($user, $raBill);

        return DB::transaction(function () use ($user, $raBill, $lockVersion, $entries): RaBill {
            $locked = RaBill::query()->lockForUpdate()->findOrFail($raBill->id);
            $this->assertEditableState($locked, $lockVersion);

            foreach ($entries as $itemId => $entry) {
                $item = $locked->items()->whereKey($itemId)->first();
                if ($item === null) {
                    continue;
                }
                $quantity = $this->normalizeQuantity($entry['this_bill_quantity'] ?? null, $item->display_order);
                $amount = null;
                if ($quantity !== null) {
                    $rate = BigDecimal::of((string) ($item->source_snapshot['rate'] ?? '0'));
                    $amount = (string) $rate->multipliedBy(BigDecimal::of($quantity))->toScale(2, RoundingMode::HalfUp);
                }
                $item->update(['this_bill_quantity' => $quantity, 'this_bill_amount' => $amount]);
            }

            $this->recomputeTotals($locked);
            $locked->lock_version = $lockVersion + 1;
            $locked->save();
            $this->audit('ra_bill.items_updated', $locked, [], ['ra_number' => $locked->ra_number]);

            return $locked->refresh()->load('items');
        });
    }

    /** Move a draft RA bill to submitted (for review). Full review/approval lands in a later phase. */
    public function submit(User $user, RaBill $raBill, int $lockVersion, ?string $remark = null): RaBill
    {
        abort_unless(app(ModuleConfigurationService::class)->isEnabled('invoices'), 404);
        if (! $user->hasPermission('invoices.submit')) {
            throw new AuthorizationException('You may not submit RA bills.');
        }
        $this->access->assertMayView($user, $raBill->revision()->firstOrFail());

        return DB::transaction(function () use ($user, $raBill, $lockVersion, $remark): RaBill {
            $locked = RaBill::query()->lockForUpdate()->findOrFail($raBill->id);
            $this->assertEditableState($locked, $lockVersion);

            if (! $locked->items()->whereNotNull('this_bill_quantity')->exists()) {
                throw ValidationException::withMessages(['items' => 'Enter at least one billed quantity before submitting.']);
            }

            $from = $locked->status;
            $locked->status = 'submitted';
            $locked->submitted_by = $user->id;
            $locked->submitted_at = now();
            $locked->lock_version = $lockVersion + 1;
            $locked->save();

            $this->recordStatus($locked, $from, 'submitted', $user, $remark);
            $this->audit('ra_bill.submitted', $locked, ['status' => $from], ['status' => 'submitted']);

            return $locked->refresh();
        });
    }

    private function assertEditableState(RaBill $raBill, int $lockVersion): void
    {
        if ((int) $raBill->lock_version !== $lockVersion) {
            throw ValidationException::withMessages(['lock_version' => 'This RA bill was changed in another session. Reload before continuing.']);
        }
        if ($raBill->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'Only a draft RA bill can be edited.']);
        }
    }

    private function assertMayEdit(User $user, RaBill $raBill): void
    {
        $this->access->assertMayView($user, $raBill->revision()->firstOrFail());
        if ($user->hasPermission('invoices.edit_all')) {
            return;
        }
        if ($user->hasPermission('invoices.edit') && (int) $raBill->created_by === (int) $user->id) {
            return;
        }
        throw new AuthorizationException('You may not edit this RA bill.');
    }

    private function normalizeQuantity(mixed $value, int $line): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        if (! is_numeric($value)) {
            throw ValidationException::withMessages(["items.$line.this_bill_quantity" => 'Enter a valid quantity.']);
        }
        try {
            $quantity = BigDecimal::of((string) $value)->toScale(4, RoundingMode::HalfUp);
        } catch (Throwable) {
            throw ValidationException::withMessages(["items.$line.this_bill_quantity" => 'Enter a valid quantity.']);
        }
        if ($quantity->isNegative()) {
            throw ValidationException::withMessages(["items.$line.this_bill_quantity" => 'Quantity cannot be negative.']);
        }

        return (string) $quantity;
    }

    private function recomputeTotals(RaBill $raBill): void
    {
        $subtotal = BigDecimal::zero();
        foreach ($raBill->items()->get() as $item) {
            if ($item->this_bill_amount !== null) {
                $subtotal = $subtotal->plus(BigDecimal::of((string) $item->this_bill_amount));
            }
        }
        $subtotal = $subtotal->toScale(2, RoundingMode::HalfUp);
        // Tax is applied during certification/invoicing in a later phase; total mirrors the subtotal for now.
        $raBill->subtotal = (string) $subtotal;
        $raBill->tax_amount = null;
        $raBill->total = (string) $subtotal;
    }

    private function recordStatus(RaBill $raBill, ?string $from, string $to, User $user, ?string $remark): void
    {
        $raBill->statusHistory()->create([
            'from_status' => $from,
            'to_status' => $to,
            'changed_by' => $user->id,
            'remark' => $remark,
            'created_at' => now(),
        ]);
    }

    /** @param array<string, mixed> $before @param array<string, mixed> $after */
    private function audit(string $action, RaBill $raBill, array $before, array $after): void
    {
        if (class_exists(AuditLogger::class)) {
            app(AuditLogger::class)->record($action, $raBill, $before, $after);
        }
    }
}
