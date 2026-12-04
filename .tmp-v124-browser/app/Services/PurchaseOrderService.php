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
use Throwable;

final class PurchaseOrderService
{
    public function __construct(private readonly QuotationAccessService $access, private readonly QuotationNumberingService $numbering) {}

    public function record(User $user, QuotationRevision $revision, string $poNumber, string $receivedDate, ?UploadedFile $attachment = null): PurchaseOrder
    {
        if (! $user->hasPermission('purchase_orders.create')) throw new AuthorizationException('You may not record purchase orders.');
        $this->access->assertMayView($user, $revision);
        $number = $this->normalizeNumber($poNumber);
        if ($number === '') throw ValidationException::withMessages(['po_number' => 'Enter a customer purchase-order number.']);
        if ($revision->review_status !== 'approved' || ! in_array($revision->commercial_status, ['Submitted', 'Negotiating'], true)) {
            throw ValidationException::withMessages(['revision' => 'Record a PO only against an internally approved quotation revision that was issued to the client.']);
        }
        if ($revision->has_unapproved_rates && (bool) app(SettingsService::class)->get('commercial.require_approved_rates_for_issue')) {
            throw ValidationException::withMessages(['revision' => 'This commercial policy requires approved rates before a PO can be recorded.']);
        }
        if ($attachment && ($attachment->getSize() > 10 * 1024 * 1024 || ! in_array($attachment->getMimeType(), ['application/pdf', 'image/jpeg', 'image/png'], true))) {
            throw ValidationException::withMessages(['attachment' => 'Attach a PDF, JPEG, or PNG copy of the customer-issued PO.']);
        }

        $extension = $attachment ? match ($attachment->getMimeType()) {
            'application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png',
            default => throw ValidationException::withMessages(['attachment' => 'Unsupported customer PO attachment type.']),
        } : null;
        $path = $attachment ? 'private/customer-pos/'.now()->format('Y/m').'/'.bin2hex(random_bytes(16)).'.'.$extension : null;
        try {
            if ($attachment && $path && ! Storage::disk('local')->put($path, file_get_contents($attachment->getRealPath()))) {
                throw ValidationException::withMessages(['attachment' => 'The customer PO attachment could not be stored.']);
            }
            return DB::transaction(function () use ($user, $revision, $number, $poNumber, $receivedDate, $path): PurchaseOrder {
                $lockedRevision = QuotationRevision::query()->lockForUpdate()->findOrFail($revision->id);
                $this->access->assertMayView($user, $lockedRevision);
                if ($lockedRevision->review_status !== 'approved' || ! in_array($lockedRevision->commercial_status, ['Submitted', 'Negotiating'], true)) {
                    throw ValidationException::withMessages(['revision' => 'This quotation is no longer available for PO recording.']);
                }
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
                    'commercial_snapshot' => $snapshot,
                ]);

                $from = $lockedRevision->commercial_status;
                $lockedRevision->commercial_status = 'PO Received';
                $lockedRevision->save();
                $lockedRevision->history()->create(['status_type' => 'commercial', 'from_status' => $from, 'to_status' => 'PO Received', 'changed_by' => $user->id, 'remark' => 'Customer PO recorded: '.trim($poNumber)]);
                $this->audit('purchase_order.recorded', $po, [], ['po_number' => $number, 'quotation_revision_id' => $lockedRevision->id]);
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
