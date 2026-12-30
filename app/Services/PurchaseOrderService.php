<?php

namespace App\Services;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderAmendment;
use App\Models\QuotationRevision;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Throwable;
use App\Services\ModuleConfigurationService;

final class PurchaseOrderService
{
    public function __construct(private readonly QuotationAccessService $access, private readonly QuotationNumberingService $numbering) {}

    public function record(User $user, QuotationRevision $revision, string $poNumber, string $receivedDate, ?UploadedFile $attachment = null, ?string $poValue = null, ?string $gstPercentage = null, ?bool $gstIncluded = null): PurchaseOrder
    {
        abort_unless(app(ModuleConfigurationService::class)->isEnabled('purchase_orders'), 404);
        if (! $user->hasPermission('add_po_details')) throw new AuthorizationException('You may not record purchase orders.');
        $this->access->assertMayView($user, $revision);
        $this->access->assertMayModifyRevision($user, $revision);
        $number = $this->normalizeNumber($poNumber);
        if ($number === '') throw ValidationException::withMessages(['po_number' => 'Enter a customer purchase-order number.']);
        if ($revision->review_status !== 'approved') {
            throw ValidationException::withMessages(['revision' => 'Record a PO only against an internally approved quotation revision.']);
        }
        if ($revision->has_unapproved_rates && (bool) app(SettingsService::class)->get('commercial.require_approved_rates_for_issue')) {
            throw ValidationException::withMessages(['revision' => 'This commercial policy requires approved rates before a PO can be recorded.']);
        }
        if (! $attachment || $attachment->getSize() > 10 * 1024 * 1024 || ! in_array($attachment->getMimeType(), ['application/pdf', 'image/jpeg', 'image/png'], true)) {
            throw ValidationException::withMessages(['customer_attachment' => 'Attach a PDF, JPEG, or PNG copy of the customer-issued PO.']);
        }

        $amounts = $poValue !== null && $gstPercentage !== null && $gstIncluded !== null
            ? $this->calculatePoAmounts($poValue, $gstPercentage, $gstIncluded)
            : [];

        $extension = $attachment ? match ($attachment->getMimeType()) {
            'application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png',
            default => throw ValidationException::withMessages(['customer_attachment' => 'Unsupported customer PO attachment type.']),
        } : null;
        $path = $attachment ? 'private/customer-pos/'.now()->format('Y/m').'/'.bin2hex(random_bytes(16)).'.'.$extension : null;
        try {
            if ($attachment && $path && ! Storage::disk('local')->put($path, file_get_contents($attachment->getRealPath()))) {
                throw ValidationException::withMessages(['attachment' => 'The customer PO attachment could not be stored.']);
            }
            return DB::transaction(function () use ($user, $revision, $number, $poNumber, $receivedDate, $path, $attachment, $amounts, $poValue, $gstPercentage, $gstIncluded): PurchaseOrder {
                $lockedRevision = QuotationRevision::query()->lockForUpdate()->findOrFail($revision->id);
                $this->access->assertMayView($user, $lockedRevision);
                $this->access->assertMayModifyRevision($user, $lockedRevision);
                if ($lockedRevision->review_status !== 'approved') {
                    throw ValidationException::withMessages(['revision' => 'This quotation is no longer approved for PO recording.']);
                }
                $latestApproved = $lockedRevision->family()->firstOrFail()->revisions()->where('review_status', 'approved')->orderByDesc('revision_number')->value('id');
                if ((int) $latestApproved !== (int) $lockedRevision->id) throw ValidationException::withMessages(['revision' => 'Record the PO against the latest approved quotation revision.']);
                if (PurchaseOrder::query()->where('client_id', $lockedRevision->client_id)->where('normalized_po_number', $number)->exists()) {
                    throw ValidationException::withMessages(['po_number' => 'This client already has a purchase order with that number.']);
                }
                $snapshot = $this->acceptedSnapshot($lockedRevision);
                $po = PurchaseOrder::query()->create([
                    'client_id' => $lockedRevision->client_id,
                    'quotation_revision_id' => $lockedRevision->id,
                    'po_number' => trim($poNumber),
                    'normalized_po_number' => $number,
                    'received_date' => $receivedDate,
                    'recorded_by' => $user->id,
                    'customer_attachment_path' => $path,
                    'customer_attachment_name' => $attachment?->getClientOriginalName(),
                    'customer_attachment_mime' => $attachment?->getMimeType(),
                    'customer_attachment_size' => $attachment?->getSize(),
                    'uploaded_at' => now(),
                    'status' => 'draft',
                    'commercial_snapshot' => $snapshot,
                    'po_value' => $poValue,
                    'gst_percentage' => $gstPercentage,
                    'gst_included' => $gstIncluded,
                    'po_subtotal' => $amounts['subtotal'] ?? null,
                    'po_gst_amount' => $amounts['gst'] ?? null,
                    'po_total_value' => $amounts['total'] ?? null,
                ]);

                $from = $lockedRevision->commercial_status;
                $lockedRevision->commercial_status = 'PO Received';
                $lockedRevision->review_status = 'po_received';
                $lockedRevision->save();
                $lockedRevision->history()->create(['status_type' => 'commercial', 'from_status' => $from, 'to_status' => 'PO Received', 'changed_by' => $user->id, 'remark' => 'Customer PO recorded: '.trim($poNumber)]);
                $lockedRevision->history()->create(['status_type' => 'review', 'from_status' => 'approved', 'to_status' => 'po_received', 'changed_by' => $user->id, 'remark' => 'Customer PO details recorded.']);
                $this->audit('purchase_order.recorded', $po, [], ['po_number' => $number, 'quotation_revision_id' => $lockedRevision->id]);
                $this->audit('purchase_order.document_uploaded', $po, [], ['filename' => $po->customer_attachment_name, 'mime' => $po->customer_attachment_mime, 'size' => $po->customer_attachment_size]);
                return $po;
            });
        } catch (QueryException $exception) {
            if ($path) Storage::disk('local')->delete($path);
            if ($exception->getCode() === '23000' || str_contains($exception->getMessage(), 'UNIQUE constraint failed')) {
                throw ValidationException::withMessages(['po_number' => 'This customer PO number has already been recorded.']);
            }
            throw $exception;
        } catch (Throwable $exception) {
            if ($path) Storage::disk('local')->delete($path);
            throw $exception;
        }
    }

    /** @return array{subtotal:string,gst:string,total:string} */
    private function calculatePoAmounts(string $value, string $percentage, bool $gstIncluded): array
    {
        $entered = BigDecimal::of($value)->toScale(2, RoundingMode::HalfUp);
        $rate = BigDecimal::of($percentage)->toScale(2, RoundingMode::Unnecessary);
        $hundred = BigDecimal::of('100');
        $zero = BigDecimal::zero()->toScale(2);

        if ($gstIncluded) {
            $subtotal = $rate->isZero()
                ? $entered
                : $entered->multipliedBy($hundred)->dividedBy($hundred->plus($rate), 2, RoundingMode::HalfUp);
            $gst = $entered->minus($subtotal)->toScale(2, RoundingMode::HalfUp);
            $total = $entered;
        } else {
            $subtotal = $entered;
            $gst = $rate->isZero() ? $zero : $subtotal->multipliedBy($rate)->dividedBy($hundred, 2, RoundingMode::HalfUp);
            $total = $subtotal->plus($gst)->toScale(2, RoundingMode::HalfUp);
        }

        return ['subtotal' => (string) $subtotal->toScale(2, RoundingMode::HalfUp), 'gst' => (string) $gst, 'total' => (string) $total];
    }

    public function transition(User $user, PurchaseOrder $purchaseOrder, string $action, ?string $note = null): PurchaseOrder
    {
        abort_unless(app(ModuleConfigurationService::class)->isEnabled('purchase_orders'), 404);
        $permission = match ($action) {
            'submit' => 'submit_po_for_approval', 'approve' => 'approve_po', 'reject' => 'reject_po', 'return' => 'return_po_for_correction',
            default => throw new \InvalidArgumentException('Unknown purchase order action.'),
        };
        if (! $user->hasPermission($permission)) throw new AuthorizationException('You may not perform this purchase-order action.');
        $this->access->assertMayView($user, $purchaseOrder->revision);
        if (in_array($action, ['reject', 'return'], true) && trim((string) $note) === '') throw ValidationException::withMessages(['note' => 'Enter a reason for this decision.']);

        return DB::transaction(function () use ($user, $purchaseOrder, $action, $note, $permission): PurchaseOrder {
            $po = PurchaseOrder::query()->lockForUpdate()->findOrFail($purchaseOrder->id);
            $this->access->assertMayView($user, $po->revision);
            if ($action === 'submit') {
                if (! in_array($po->status, ['draft', 'returned'], true)) throw ValidationException::withMessages(['status' => 'Only a draft or returned PO can be submitted.']);
                $reconciliation = $this->lineReconciliationValueState($po);
                if (! $reconciliation['complete']) {
                    throw ValidationException::withMessages(['line_reconciliation' => 'Enter a unit, quantity, and rate for every PO line before submitting for approval.']);
                }
                if (! $reconciliation['matches']) {
                    throw ValidationException::withMessages(['line_reconciliation' => 'The total of the PO line amounts must match the customer PO value before submitting for approval.']);
                }
                $from = $po->status;
                $po->status = 'submitted';
                $po->submitted_by = $user->id;
                $po->submitted_at = now();
                $po->decided_by = null;
                $po->decided_at = null;
                $po->decision_note = null;
            } else {
                if ($po->status !== 'submitted') throw ValidationException::withMessages(['status' => 'Only a submitted PO can receive a decision.']);
                if ($action === 'approve' && ! $this->mayDecideApproval($user, $po)) {
                    throw new AuthorizationException('You cannot approve a PO you created or submitted without self-approval permission.');
                }
                $from = $po->status;
                $po->status = match ($action) { 'approve' => 'approved', 'reject' => 'rejected', 'return' => 'returned' };
                $po->decided_by = $user->id;
                $po->decided_at = now();
                $po->decision_note = trim((string) $note) ?: null;
            }
            $po->save();
            $this->audit('purchase_order.'.$action, $po, ['status' => $from], ['status' => $po->status, 'note' => $po->decision_note, 'permission' => $permission]);
            return $po->refresh();
        });
    }

    /** Whether the user is an approving authority for this PO, including the self-approval rule. */
    public function mayDecideApproval(User $user, PurchaseOrder $purchaseOrder): bool
    {
        if (! $user->hasPermission('approve_po')) return false;
        $isOwnPo = in_array((int) $user->id, [(int) $purchaseOrder->recorded_by, (int) $purchaseOrder->submitted_by], true);

        return ! $isOwnPo || $user->hasPermission('self_approve_po');
    }

    /** Preparers edit lines before submission; the approving authority edits them while the PO awaits a decision. */
    public function mayEditLines(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return match ($purchaseOrder->status) {
            'draft', 'returned' => $user->hasPermission('edit_po_details'),
            'submitted' => $this->mayDecideApproval($user, $purchaseOrder),
            default => false,
        };
    }

    /** @return array{line_total:string, customer_value:?string, complete:bool, matches:bool} */
    public function lineReconciliationValueState(PurchaseOrder $purchaseOrder): array
    {
        $quotedLines = $purchaseOrder->commercial_snapshot['lines'] ?? [];
        $entries = $purchaseOrder->line_reconciliation ?? [];
        $lineTotal = BigDecimal::zero()->toScale(2, RoundingMode::HalfUp);
        $complete = $quotedLines !== []
            && is_array($entries)
            && count($entries) === count($quotedLines)
            && $purchaseOrder->po_value !== null;

        foreach ($quotedLines as $index => $_line) {
            $entry = $entries[$index] ?? null;
            if (! is_array($entry)
                || trim((string) ($entry['unit'] ?? '')) === ''
                || trim((string) ($entry['quantity'] ?? '')) === ''
                || trim((string) ($entry['rate'] ?? '')) === '') {
                $complete = false;
                continue;
            }

            try {
                $quantity = BigDecimal::of((string) $entry['quantity']);
                $rate = BigDecimal::of((string) $entry['rate']);
                if ($quantity->isNegative() || $rate->isNegative()) {
                    $complete = false;
                    continue;
                }
                $lineTotal = $lineTotal->plus($quantity->multipliedBy($rate)->toScale(2, RoundingMode::HalfUp));
            } catch (Throwable) {
                $complete = false;
            }
        }

        $lineTotal = $lineTotal->toScale(2, RoundingMode::HalfUp);
        $customerValue = $purchaseOrder->po_value === null
            ? null
            : (string) BigDecimal::of((string) $purchaseOrder->po_value)->toScale(2, RoundingMode::HalfUp);

        return [
            'line_total' => (string) $lineTotal,
            'customer_value' => $customerValue,
            'complete' => $complete,
            'matches' => $complete && $customerValue !== null && $lineTotal->compareTo(BigDecimal::of($customerValue)) === 0,
        ];
    }

    /** @param array<int|string, array{unit:string,quantity?:string|null,rate?:string|null}> $entries */
    public function saveLineReconciliation(User $user, PurchaseOrder $purchaseOrder, array $entries): PurchaseOrder
    {
        abort_unless(app(ModuleConfigurationService::class)->isEnabled('purchase_orders'), 404);
        if (! $user->hasPermission('edit_po_details') && ! $user->hasPermission('approve_po')) throw new AuthorizationException('You may not edit PO line details.');
        $this->access->assertMayView($user, $purchaseOrder->revision);
        $this->access->assertMayModifyRevision($user, $purchaseOrder->revision);

        return DB::transaction(function () use ($user, $purchaseOrder, $entries): PurchaseOrder {
            $po = PurchaseOrder::query()->lockForUpdate()->findOrFail($purchaseOrder->id);
            $this->access->assertMayView($user, $po->revision);
            $this->access->assertMayModifyRevision($user, $po->revision);
            if (! in_array($po->status, ['draft', 'returned', 'submitted'], true)) {
                throw ValidationException::withMessages(['line_reconciliation' => 'PO line details cannot be changed after the PO has been decided.']);
            }
            if (! $this->mayEditLines($user, $po)) throw new AuthorizationException('Only the approving authority may edit line details of a submitted PO.');

            $quotedLines = $po->commercial_snapshot['lines'] ?? [];
            if (count($entries) !== count($quotedLines)) {
                throw ValidationException::withMessages(['line_reconciliation' => 'Submit one PO entry for each accepted quotation line.']);
            }

            $normalized = [];
            foreach ($quotedLines as $index => $line) {
                $entry = $entries[$index] ?? null;
                if (! is_array($entry)) {
                    throw ValidationException::withMessages(['line_reconciliation' => 'The PO line entries do not match the accepted quotation. Reload and try again.']);
                }
                $unit = trim((string) ($entry['unit'] ?? ''));
                if ($unit === '') throw ValidationException::withMessages(["line_reconciliation.$index.unit" => 'Enter the unit shown on the customer PO.']);
                $normalized[$index] = [
                    'unit' => mb_substr($unit, 0, 80),
                    'quantity' => ($entry['quantity'] ?? null) === null || trim((string) $entry['quantity']) === '' ? null : (string) $entry['quantity'],
                    'rate' => ($entry['rate'] ?? null) === null || trim((string) $entry['rate']) === '' ? null : (string) $entry['rate'],
                ];
            }

            $before = $po->line_reconciliation ?? [];
            $po->line_reconciliation = $normalized;
            // A submitted PO must stay approvable, so an approver's edit is saved only when it still matches.
            if ($po->status === 'submitted') {
                $state = $this->lineReconciliationValueState($po);
                if (! $state['complete']) {
                    throw ValidationException::withMessages(['line_reconciliation' => 'Enter a unit, quantity, and rate for every PO line.']);
                }
                if (! $state['matches']) {
                    throw ValidationException::withMessages(['line_reconciliation' => "The PO line total ({$state['line_total']}) must match the customer PO value ({$state['customer_value']}). Nothing was saved."]);
                }
            }
            $po->save();
            $this->audit($po->status === 'submitted' ? 'purchase_order.line_reconciliation_edited_by_approver' : 'purchase_order.line_reconciliation_saved', $po, ['lines' => $before], ['lines' => $normalized]);
            return $po->refresh();
        });
    }

    /** @param array{po_number:string,received_date:string,po_value:int|float|string,gst_percentage:int|float|string,gst_included:bool|int|string} $changes */
    public function updateDetails(User $user, PurchaseOrder $purchaseOrder, array $changes, ?UploadedFile $attachment = null): PurchaseOrder
    {
        abort_unless(app(ModuleConfigurationService::class)->isEnabled('purchase_orders'), 404);
        if (! $user->hasPermission('edit_po_details')) throw new AuthorizationException('You may not edit PO details.');
        $this->access->assertMayView($user, $purchaseOrder->revision);
        $this->access->assertMayModifyRevision($user, $purchaseOrder->revision);
        $number = $this->normalizeNumber($changes['po_number']);
        if ($number === '') throw ValidationException::withMessages(['po_number' => 'Enter a customer purchase-order number.']);
        if ($attachment && ($attachment->getSize() > 10 * 1024 * 1024 || ! in_array($attachment->getMimeType(), ['application/pdf', 'image/jpeg', 'image/png'], true))) throw ValidationException::withMessages(['customer_attachment' => 'Attach a PDF, JPEG, or PNG copy of the customer-issued PO.']);
        $gstIncluded = (bool) $changes['gst_included'];
        $amounts = $this->calculatePoAmounts((string) $changes['po_value'], (string) $changes['gst_percentage'], $gstIncluded);
        $path = null;
        if ($attachment) {
            $extension = match ($attachment->getMimeType()) { 'application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png' };
            $path = 'private/customer-pos/'.now()->format('Y/m').'/'.bin2hex(random_bytes(16)).'.'.$extension;
            if (! Storage::disk('local')->put($path, file_get_contents($attachment->getRealPath()))) throw ValidationException::withMessages(['customer_attachment' => 'The customer PO attachment could not be stored.']);
        }
        $oldPath = null;
        try {
            $updated = DB::transaction(function () use ($user, $purchaseOrder, $changes, $number, $attachment, $path, $gstIncluded, $amounts, &$oldPath): PurchaseOrder {
                $po = PurchaseOrder::query()->lockForUpdate()->findOrFail($purchaseOrder->id);
                $this->access->assertMayView($user, $po->revision);
                $this->access->assertMayModifyRevision($user, $po->revision);
                if (! in_array($po->status, ['draft', 'returned'], true)) throw ValidationException::withMessages(['status' => 'PO details cannot be changed after submission.']);
                if (PurchaseOrder::query()->where('client_id', $po->client_id)->where('normalized_po_number', $number)->where('id', '!=', $po->id)->exists()) throw ValidationException::withMessages(['po_number' => 'This client already has a purchase order with that number.']);
                $auditState = static fn (PurchaseOrder $order): array => [
                    'po_number' => $order->po_number, 'received_date' => $order->received_date->format('Y-m-d'), 'attachment' => $order->customer_attachment_name,
                    'po_value' => $order->po_value, 'gst_percentage' => $order->gst_percentage, 'gst_included' => $order->gst_included, 'po_total_value' => $order->po_total_value,
                ];
                $before = $auditState($po);
                $po->po_number = trim($changes['po_number']);
                $po->normalized_po_number = $number;
                $po->received_date = $changes['received_date'];
                $po->po_value = (string) $changes['po_value'];
                $po->gst_percentage = (string) $changes['gst_percentage'];
                $po->gst_included = $gstIncluded;
                $po->po_subtotal = $amounts['subtotal'];
                $po->po_gst_amount = $amounts['gst'];
                $po->po_total_value = $amounts['total'];
                if ($attachment && $path) {
                    $oldPath = $po->customer_attachment_path;
                    $po->customer_attachment_path = $path;
                    $po->customer_attachment_name = $attachment->getClientOriginalName();
                    $po->customer_attachment_mime = $attachment->getMimeType();
                    $po->customer_attachment_size = $attachment->getSize();
                    $po->uploaded_at = now();
                }
                $po->save();
                $this->audit($attachment ? 'purchase_order.document_replaced' : 'purchase_order.details_updated', $po, $before, $auditState($po));
                return $po->refresh();
            });
            if ($oldPath) Storage::disk('local')->delete($oldPath);
            return $updated;
        } catch (Throwable $exception) {
            if ($path) Storage::disk('local')->delete($path);
            throw $exception;
        }
    }

    /** @param array<string, mixed> $changes */
    public function amend(User $user, PurchaseOrder $purchaseOrder, array $changes, string $reason): PurchaseOrderAmendment
    {
        if (! $user->hasPermission('purchase_orders.amend')) throw new AuthorizationException('You may not amend purchase-order records.');
        if (! $user->hasPermission('purchase_orders.view')) throw new AuthorizationException('You may not view this purchase-order record.');
        $mayViewQuote = $user->hasPermission('quotations.view_all')
            || ($user->hasPermission('quotations.view_own') && (int) $purchaseOrder->revision->prepared_by === (int) $user->id);
        if (! $mayViewQuote) throw new AuthorizationException('You may not amend this purchase-order record.');
        if (trim($reason) === '') throw ValidationException::withMessages(['reason' => 'Explain why this PO record is being amended.']);

        return DB::transaction(function () use ($user, $purchaseOrder, $changes, $reason): PurchaseOrderAmendment {
            $locked = PurchaseOrder::query()->lockForUpdate()->findOrFail($purchaseOrder->id);
            $before = [
                'po_number' => $locked->po_number,
                'normalized_po_number' => $locked->normalized_po_number,
                'received_date' => $locked->received_date->format('Y-m-d'),
            ];
            $next = $before;
            if (array_key_exists('po_number', $changes)) {
                $next['po_number'] = trim((string) $changes['po_number']);
                $next['normalized_po_number'] = $this->normalizeNumber($next['po_number']);
            }
            if (array_key_exists('received_date', $changes)) $next['received_date'] = (string) $changes['received_date'];
            if ($next['po_number'] === '' || $next['normalized_po_number'] === '') throw ValidationException::withMessages(['po_number' => 'Enter a customer PO number.']);
            if (PurchaseOrder::query()->where('client_id', $locked->client_id)->where('normalized_po_number', $next['normalized_po_number'])->where('id', '!=', $locked->id)->exists()) {
                throw ValidationException::withMessages(['po_number' => 'This client already has a purchase order with that number.']);
            }
            $amendmentNumber = ((int) $locked->amendments()->max('amendment_number')) + 1;
            $amendment = $locked->amendments()->create([
                'amendment_number' => $amendmentNumber,
                'amended_by' => $user->id,
                'reason' => trim($reason),
                'before_snapshot' => $before,
                'after_snapshot' => $next,
            ]);
            $locked->forceFill($next)->save();
            $this->audit('purchase_order.amended', $locked, $before, $next + ['reason' => trim($reason)]);
            return $amendment;
        });
    }

    private function normalizeNumber(string $poNumber): string
    {
        return mb_strtoupper((string) preg_replace('/\s+/u', ' ', trim($poNumber)));
    }

    /** @return array<string, mixed> */
    private function acceptedSnapshot(QuotationRevision $revision): array
    {
        return [
            'quotation_number' => $this->numbering->display($revision->family, $revision->revision_number),
            'client' => $revision->client_snapshot,
            'project_name' => $revision->project_name,
            'location' => $revision->location,
            'subject' => $revision->subject,
            'tax_percent' => (string) $revision->tax_percent,
            'subtotal' => (string) $revision->subtotal,
            'tax_amount' => (string) $revision->tax_amount,
            'grand_total' => (string) $revision->grand_total,
            'lines' => $revision->lines()->get()->map(fn ($line): array => [
                'item_code' => $line->item_code,
                'title' => $line->title,
                'description' => $line->description,
                'unit' => $line->unit_name,
                'quantity' => (string) $line->quantity,
                'selling_rate' => (string) $line->selling_rate,
                'amount' => (string) $line->amount,
            ])->all(),
        ];
    }

    /** @param array<string, mixed> $before @param array<string, mixed> $after */
    private function audit(string $action, PurchaseOrder $po, array $before, array $after): void
    {
        if (class_exists(\App\Services\AuditLogger::class)) app(\App\Services\AuditLogger::class)->record($action, $po, $before, $after);
    }
}
