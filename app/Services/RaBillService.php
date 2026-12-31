<?php

namespace App\Services;

use App\Models\PurchaseOrder;
use App\Models\RaBill;
use App\Models\RaBillingProfile;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class RaBillService
{
    public function __construct(
        private readonly QuotationAccessService $access,
        private readonly RaBillNumberingService $numbering,
        private readonly RaBillingService $billing,
    ) {}

    /**
     * Draft a running-account bill from an APPROVED purchase order, billing each line at the unit, quantity
     * and rate entered from the customer PO. Billing never writes PO/quotation data.
     */
    public function createDraftFromPurchaseOrder(User $user, PurchaseOrder $purchaseOrder, ?string $invoiceNumber = null, ?string $invoiceDate = null, bool $isFinal = false): RaBill
    {
        abort_unless(app(ModuleConfigurationService::class)->isEnabled('invoices'), 404);
        if (! $user->hasPermission('invoices.create')) {
            throw new AuthorizationException('You may not create RA bills.');
        }

        $invoiceNumber = trim((string) $invoiceNumber);
        Validator::make(['invoice_number' => $invoiceNumber ?: null, 'invoice_date' => $invoiceDate], [
            'invoice_number' => ['nullable', 'string', 'max:64', 'unique:ra_bills,invoice_number'],
            'invoice_date' => ['nullable', 'date_format:Y-m-d'],
        ])->validate();

        return DB::transaction(function () use ($user, $purchaseOrder, $invoiceNumber, $invoiceDate, $isFinal): RaBill {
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

            $number = $this->numbering->allocate();
            $sequence = (int) RaBill::query()->where('purchase_order_id', $po->id)->max('sequence') + 1;

            $this->billing->prepare($po);
            $profile = RaBillingProfile::query()->where('purchase_order_id', $po->id)->firstOrFail();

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
                'invoice_number' => $invoiceNumber ?: $number['ra_number'],
                'invoice_date' => $invoiceDate ?: now()->toDateString(),
                'is_final' => $isFinal,
                // A PO normally keeps one place of supply, so the next bill starts with the previous bill's GST type.
                // The first bill takes it from the client and supplier GSTINs.
                'gst_type' => RaBill::query()->where('purchase_order_id', $po->id)->orderByDesc('sequence')->value('gst_type')
                    ?? RaBillingService::gstTypeFor($profile->client_gstin, $profile->supplier_gstin) ?? 'cgst_sgst',
                'created_by' => $user->id,
                'lock_version' => 1,
            ]);

            $this->billing->recalculate($po);

            $this->recordStatus($raBill, null, 'draft', $user, 'RA bill drafted from approved purchase order.');
            $this->audit('ra_bill.drafted', $raBill, [], ['ra_number' => $raBill->ra_number, 'purchase_order_id' => $po->id, 'sequence' => $raBill->sequence]);

            return $raBill->refresh()->load('items');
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
            $po = PurchaseOrder::query()->lockForUpdate()->findOrFail($raBill->purchase_order_id);
            $locked = RaBill::query()->lockForUpdate()->findOrFail($raBill->id);
            $this->assertEditableState($locked, $lockVersion);

            // Submitted bills are frozen, so they must be submitted in order: an open earlier bill could still change this claim.
            $earlierDraft = RaBill::query()->where('purchase_order_id', $locked->purchase_order_id)
                ->where('sequence', '<', $locked->sequence)->where('status', 'draft')->orderBy('sequence')->first();
            if ($earlierDraft !== null) {
                throw ValidationException::withMessages(['status' => 'Submit RA'.$earlierDraft->sequence.' first. Its measurements still affect this bill.']);
            }
            if (! $locked->items()->where('this_bill_quantity', '!=', 0)->exists()) {
                throw ValidationException::withMessages(['items' => 'Enter at least one measurement that can be claimed before submitting.']);
            }

            // Bring the stored totals in line with the particulars copied below, then freeze both.
            $this->billing->recalculate($po);
            $locked->refresh();
            $from = $locked->status;
            $locked->submitted_particulars = $this->billing->particulars($po);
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
