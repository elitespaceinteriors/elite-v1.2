<?php

namespace App\Support;

use App\Models\PurchaseOrder;
use App\Models\RaBill;
use App\Models\RaMeasurement;
use App\Models\User;
use App\Services\RaBillingCalculator;
use App\Services\RaBillingService;
use App\Services\RaBillWorkbook;
use App\Support\IndianNumber as N;
use Brick\Math\BigDecimal;

/** JSON shown by the mobile apps. Figures are formatted here, so the apps never calculate or round. */
final class MobileBillPresenter
{
    public function __construct(
        private readonly RaBillingService $billing,
        private readonly RaBillingCalculator $calculator,
        private readonly RaBillWorkbook $workbook,
    ) {}

    /** @return array<string, mixed> */
    public static function listed(RaBill $bill): array
    {
        return [
            'id' => $bill->id, 'ra_number' => $bill->ra_number, 'sequence' => $bill->sequence, 'is_final' => $bill->is_final,
            'status' => $bill->status, 'client' => $bill->client?->company_name ?? '', 'project' => $bill->project_name ?? '',
            'po_number' => $bill->purchaseOrder?->po_number ?? '', 'total' => $bill->total === null ? '—' : N::money($bill->total),
        ];
    }

    /** @return array<string, mixed> */
    public static function purchaseOrder(PurchaseOrder $po): array
    {
        return [
            'id' => $po->id, 'po_number' => $po->po_number, 'client' => $po->client?->company_name ?? '',
            'project' => $po->commercial_snapshot['project_name'] ?? '', 'location' => $po->commercial_snapshot['location'] ?? '',
            'item_count' => count($po->commercial_snapshot['lines'] ?? []),
        ];
    }

    /** @return array<string, mixed> values as the user types them: metres, no grouping, blank for zero dimensions */
    public static function line(RaMeasurement $line): array
    {
        $metres = fn ($mm): string => BigDecimal::of($mm)->isZero() ? '' : self::plain(BigDecimal::of($mm)->multipliedBy('0.001'));

        return [
            'uuid' => $line->uuid, 'revision' => (int) $line->revision, 'location' => $line->location, 'count' => self::plain(BigDecimal::of($line->count)),
            'length' => $metres($line->length_mm), 'width' => $metres($line->width_mm), 'height' => $metres($line->height_mm), 'basis' => $line->basis,
        ];
    }

    /** @return array<string, mixed> one bill with every item and line, so a phone can keep it for offline use */
    public function bill(User $user, RaBill $bill): array
    {
        $context = $this->billing->context($bill->purchaseOrder()->with('client')->firstOrFail());
        $bill = $context['bills']->firstWhere('id', $bill->id);
        $bill->setRelation('purchaseOrder', $context['purchaseOrder'])->setRelation('client', $context['purchaseOrder']->client)->load('statusHistory.changedBy');
        $summary = $this->billing->summary($context, $bill);
        $lines = $context['measurements']->groupBy(['ra_billing_item_id', 'ra_bill_id']);
        $earlier = $context['bills']->where('sequence', '<', $bill->sequence);
        $present = fn ($line, $item): array => self::line($line) + ['quantity' => N::format((string) $this->calculator->quantity($line, $item)).' '.$item->uom];

        return self::listed($bill) + [
            'invoice_number' => $bill->invoice_number, 'invoice_date' => $bill->invoice_date?->format('d M Y'), 'lock_version' => (int) $bill->lock_version,
            'subtotal' => N::money($bill->subtotal), 'tax' => N::money($bill->tax_amount), 'tax_label' => $bill->gst_type === 'igst' ? 'IGST' : 'CGST + SGST',
            'claim' => N::money($summary['claim']), 'cumulative' => N::money($summary['cumulative']), 'excess' => N::money($summary['excess']),
            'has_excess' => BigDecimal::of($summary['excess'])->isPositive(),
            'can' => [
                'edit' => $this->billing->mayEdit($user, $bill),
                'submit' => $bill->status === 'draft' && $user->hasPermission('invoices.submit'),
                'download' => $user->hasPermission('invoices.download'),
            ],
            'sheets' => array_keys($this->workbook->build($context, $bill)),
            'items' => $context['items']->map(function ($item) use ($context, $bill, $lines, $earlier, $present): array {
                $figure = $context['figures'][$item->id][$bill->id];
                $quantity = fn (string $key): string => N::format($figure[$key]).' '.$item->uom;

                return [
                    'id' => $item->id, 'number' => $item->item_no, 'section' => $item->section ?? '', 'title' => $item->title, 'description' => $item->description ?? '',
                    'uom' => $item->uom, 'mode' => $item->mode, 'is_extra' => $item->is_extra,
                    'po_quantity' => N::format($item->approved_quantity, 4).' '.$item->uom, 'rate' => N::money($item->rate),
                    'measured' => $quantity('measured'), 'limit' => $quantity('limit'), 'previous' => $quantity('previous'),
                    'claim' => $quantity('claim'), 'amount' => N::money($figure['amount']), 'pending' => $quantity('pending'),
                    'over_limit' => BigDecimal::of($figure['pending'])->isPositive(), 'correction' => BigDecimal::of($figure['claim'])->isNegative(),
                    'lines' => collect($lines[$item->id][$bill->id] ?? [])->map(fn ($line) => $present($line, $item))->values()->all(),
                    'earlier' => $earlier->filter(fn ($old) => isset($lines[$item->id][$old->id]))->map(fn ($old): array => [
                        'sequence' => $old->sequence, 'claim' => N::format($context['figures'][$item->id][$old->id]['claim']).' '.$item->uom,
                        'lines' => collect($lines[$item->id][$old->id])->map(fn ($line) => $present($line, $item))->values()->all(),
                    ])->values()->all(),
                ];
            })->values()->all(),
            'history' => $bill->statusHistory->map(fn ($event): array => [
                'status' => $event->to_status, 'by' => $event->changedBy?->name ?? '', 'at' => $event->created_at?->format('d M Y H:i') ?? '', 'remark' => $event->remark ?? '',
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed>|null the same sheet the website, PDF and Excel print */
    public function sheet(RaBill $bill, string $name): ?array
    {
        $sheet = $this->workbook->build($this->billing->context($bill->purchaseOrder), $bill)[$name] ?? null;
        if ($sheet === null) return null;

        return [
            'name' => $sheet['name'], 'head' => $sheet['head'], 'widths' => $sheet['widths'], 'merges' => $sheet['merges'], 'portrait' => $sheet['portrait'],
            'rows' => array_map(fn (array $row): array => array_map(fn (array $cell): array => [
                str_starts_with($cell[1], 'num') && $cell[0] !== '' ? N::format($cell[0]) : (string) $cell[0], $cell[1],
            ], array_values($row)), $sheet['rows']),
        ];
    }

    private static function plain(BigDecimal $value): string
    {
        return str_replace(',', '', N::format((string) $value, 7));
    }
}
