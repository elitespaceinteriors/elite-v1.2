<?php

namespace App\Services;

use App\Models\QuotationRevision;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final class QuotationExportPresenter
{
    /** @return array<string, mixed> */
    public function present(QuotationRevision $revision): array
    {
        $settings = app(SettingsService::class);
        $categories = [];
        $lineNumber = 0;

        foreach ($revision->lines->groupBy(fn ($line) => $line->category_name ?: 'Uncategorized') as $name => $lines) {
            $subtotal = BigDecimal::zero();
            $items = [];

            foreach ($lines as $line) {
                $lineNumber++;
                $subtotal = $subtotal->plus(BigDecimal::of((string) $line->amount));
                $items[] = [
                    'index' => str_pad((string) $lineNumber, 2, '0', STR_PAD_LEFT),
                    'title' => $line->title,
                    'description' => $line->description,
                    'unit' => $line->unit_name,
                    'qty' => number_format((float) $line->quantity, 2, '.', ','),
                    'rate' => number_format((float) $line->selling_rate, 2, '.', ','),
                    'amount' => number_format((float) $line->amount, 2, '.', ','),
                    'numeric_qty' => (float) $line->quantity,
                    'numeric_rate' => (float) $line->selling_rate,
                    'numeric_amount' => (float) $line->amount,
                    'line' => $line,
                ];
            }

            $categories[] = [
                'name' => (string) $name,
                'description' => $lines->first()->category_description,
                'item_count' => count($items),
                'subtotal' => number_format((float) (string) $subtotal->toScale(2, RoundingMode::HalfUp), 2, '.', ','),
                'numeric_subtotal' => (float) (string) $subtotal->toScale(2, RoundingMode::HalfUp),
                'items' => $items,
            ];
        }

        return [
            'company' => [
                'name' => $settings->get('company.name') ?: 'Elite Space Interiors',
                'address' => $settings->get('company.address') ?: null,
                'phone' => $settings->get('company.phone') ?: null,
                'email' => $settings->get('company.email') ?: null,
                'website' => $settings->get('company.website') ?: null,
                'gstin' => $settings->get('company.gstin') ?: null,
            ],
            'quotationNumber' => $revision->family->quotation_number.'-R'.$revision->revision_number,
            'issuedAt' => $revision->quotation_date?->format('d M Y') ?? '—',
            'client' => [
                'name' => $revision->client_snapshot['company_name'] ?? '—',
                'gstin' => $revision->client_snapshot['gstin'] ?? null,
                'address' => $revision->client_snapshot['billing_address'] ?? null,
                'project' => $revision->project_name,
                'location' => $revision->location,
                'subject' => $revision->subject,
                'reference' => $revision->reference,
            ],
            'preparedBy' => [
                'name' => $revision->preparer?->name ?? '—',
                'phone' => $revision->preparer?->phone_number,
                'email' => $revision->preparer?->email,
            ],
            'reviewedBy' => [
                'name' => $revision->reviewer?->name ?? 'Not reviewed',
                'phone' => $revision->reviewer?->phone_number,
                'email' => $revision->reviewer?->email,
            ],
            'categories' => $categories,
            'subtotal' => number_format((float) $revision->subtotal, 2, '.', ','),
            'taxPercent' => number_format((float) $revision->tax_percent, 2, '.', ','),
            'taxAmount' => number_format((float) $revision->tax_amount, 2, '.', ','),
            'grandTotal' => number_format((float) $revision->grand_total, 2, '.', ','),
            'numericSubtotal' => (float) $revision->subtotal,
            'numericTaxPercent' => (float) $revision->tax_percent,
            'numericTaxAmount' => (float) $revision->tax_amount,
            'numericGrandTotal' => (float) $revision->grand_total,
            'terms' => $revision->terms,
            'termsItems' => array_values(array_filter(array_map(
                fn (string $term): string => trim((string) preg_replace('/^\s*\d+[.)]\s*/', '', $term)),
                preg_split('/\r\n|\r|\n/', (string) $revision->terms) ?: [],
            ), fn (string $term): bool => $term !== '')),
            'inclusions' => $revision->inclusions,
            'exclusions' => $revision->exclusions,
            'customColumns' => $revision->customColumns,
        ];
    }
}
