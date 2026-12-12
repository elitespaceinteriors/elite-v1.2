<?php

namespace App\Services;

use App\Models\Client;
use App\Models\QuotationCustomColumn;
use App\Models\QuotationCustomValue;
use App\Models\QuotationDraft;
use App\Models\QuotationFamily;
use App\Models\QuotationLine;
use App\Models\QuotationRevision;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

final class QuotationDraftPdfService
{
    public function download(QuotationDraft $draft): Response
    {
        abort_unless($draft->committed_revision_id === null, 409, 'This quotation is no longer a draft.');
        $draft->loadMissing(['family', 'sourceRevision.family', 'creator']);

        $revision = $this->makeRevision($draft);
        $export = app(QuotationExportPresenter::class)->present($revision);
        $pdf = Pdf::loadView('quotations.pdf', [
            'revision' => $revision,
            'export' => $export,
            'isDraftDownload' => true,
        ])->setPaper('a4', $revision->customColumns->count() > 3 ? 'landscape' : 'portrait');
        $pdf->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
        $pdf->render();

        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $fontMetrics = $dompdf->getFontMetrics();
        $font = $fontMetrics->getFont('DejaVu Sans', 'normal');
        $fontSize = 8.5;
        $rightMargin = 18 * 72 / 25.4;
        $text = 'Page {PAGE_NUM} of {PAGE_COUNT}';
        $textWidth = $fontMetrics->getTextWidth('Page 999 of 999', $font, $fontSize);
        $canvas->page_text(
            $canvas->get_width() - $rightMargin - $textWidth,
            $canvas->get_height() - 36,
            $text,
            $font,
            $fontSize,
            [0.39, 0.45, 0.55],
        );

        $number = $revision->family->quotation_number.'-R'.$revision->revision_number;
        $filename = str_replace(['/', '\\'], '-', $number).'-DRAFT.pdf';
        // Livewire only converts streamed or binary-file responses into a
        // browser download effect. DomPDF's download() returns a regular
        // Response, which Livewire silently serializes instead of downloading.
        $response = response()->streamDownload(
            static function () use ($pdf): void {
                echo $pdf->output();
            },
            $filename,
            ['Content-Type' => 'application/pdf'],
        );
        $response->headers->set('Cache-Control', 'private, no-store, no-cache, must-revalidate');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Expires', '0');

        return $response;
    }

    private function makeRevision(QuotationDraft $draft): QuotationRevision
    {
        $payload = $draft->payload ?? [];
        $source = $draft->sourceRevision;
        $family = $draft->family ?? $source?->family;
        $family ??= new QuotationFamily(['quotation_number' => 'DRAFT']);

        $client = filled($draft->client_id) ? Client::withTrashed()->find($draft->client_id) : null;
        $preparer = $draft->creator ?? User::query()->find($draft->created_by);
        $columns = collect($payload['custom_columns'] ?? [])->values()->map(
            function (array $column, int $index): QuotationCustomColumn {
                $model = new QuotationCustomColumn([
                'id' => $index,
                'label' => (string) ($column['label'] ?? 'Custom'),
                'value_type' => ($column['value_type'] ?? 'text') === 'image' ? 'image' : 'text',
                'display_order' => $index,
                ]);
                $model->setAttribute('id', $index);
                return $model;
            },
        );

        $subtotal = BigDecimal::zero();
        $lines = collect($payload['lines'] ?? [])->values()->map(function (array $values, int $index) use ($draft, $columns, &$subtotal): QuotationLine {
            $quantity = $this->safeDecimal($values['quantity'] ?? null);
            $rate = $this->safeDecimal($values['selling_rate'] ?? null);
            if ($quantity->isLessThanOrEqualTo('0')) $quantity = BigDecimal::zero();
            if ($rate->isLessThan('0')) $rate = BigDecimal::zero();
            $amount = $quantity->multipliedBy($rate)->toScale(2, RoundingMode::HalfUp);
            $subtotal = $subtotal->plus($amount);

            $line = new QuotationLine([
                'id' => $index,
                'display_order' => $index,
                'item_code' => $values['item_code'] ?? null,
                'title' => filled($values['title'] ?? null) ? $values['title'] : 'Untitled item',
                'description' => $values['description'] ?? null,
                'category_name' => filled($values['category_name'] ?? null) ? $values['category_name'] : 'Uncategorized',
                'category_description' => $values['category_description'] ?? null,
                'unit_name' => $values['unit_name'] ?? '—',
                'quantity' => (string) $quantity->toScale(2, RoundingMode::HalfUp),
                'selling_rate' => (string) $rate->toScale(2, RoundingMode::HalfUp),
                'amount' => (string) $amount,
            ]);
            $line->setAttribute('id', $index);

            $customValues = $columns->map(function (QuotationCustomColumn $column, int $columnIndex) use ($draft, $values, $index): QuotationCustomValue {
                $textValue = $values['custom_values'][$columnIndex] ?? null;
                $imagePath = $values['custom_images'][$columnIndex] ?? null;
                $value = new QuotationCustomValue([
                    'quotation_custom_column_id' => $column->id,
                    'text_value' => is_scalar($textValue) ? (string) $textValue : null,
                    'private_image_path' => is_string($imagePath) ? $imagePath : null,
                ]);
                $prefix = 'private/quotation-drafts/'.$draft->id.'/';
                if ($column->value_type === 'image' && is_string($imagePath)
                    && Str::startsWith($imagePath, $prefix) && Storage::disk('local')->exists($imagePath)) {
                    $extension = strtolower(pathinfo($imagePath, PATHINFO_EXTENSION));
                    $mime = match ($extension) { 'png' => 'image/png', 'webp' => 'image/webp', default => 'image/jpeg' };
                    $value->setAttribute('image_data_uri', 'data:'.$mime.';base64,'.base64_encode(Storage::disk('local')->get($imagePath)));
                    $value->setAttribute('image_url', route('quotations.drafts.images.show', [$draft->id, $index, $columnIndex]));
                }

                return $value;
            });
            $line->setRelation('customValues', $customValues);

            return $line;
        });

        $taxPercent = $this->safeDecimal($payload['tax_percent'] ?? '0');
        if ($taxPercent->isLessThan('0') || $taxPercent->isGreaterThan('100')) $taxPercent = BigDecimal::zero();
        $subtotal = $subtotal->toScale(2, RoundingMode::HalfUp);
        $taxAmount = $subtotal->multipliedBy($taxPercent)->dividedBy('100', 2, RoundingMode::HalfUp);

        $revision = new QuotationRevision([
            'revision_number' => $source?->revision_number ?? 0,
            'client_snapshot' => $client ? [
                'company_name' => $client->company_name,
                'gstin' => $client->gstin,
                'billing_address' => $client->billing_address,
            ] : [],
            'project_name' => $payload['project_name'] ?? null,
            'location' => $payload['location'] ?? null,
            'subject' => $payload['subject'] ?? null,
            'reference' => $payload['reference'] ?? null,
            'quotation_date' => $draft->last_saved_at?->toDateString() ?? now()->toDateString(),
            'tax_percent' => (string) $taxPercent->toScale(2, RoundingMode::HalfUp),
            'terms' => $payload['terms'] ?? null,
            'inclusions' => $payload['inclusions'] ?? null,
            'exclusions' => $payload['exclusions'] ?? null,
            'custom_fields' => $payload['custom_fields'] ?? [],
            'subtotal' => (string) $subtotal,
            'tax_amount' => (string) $taxAmount,
            'grand_total' => (string) $subtotal->plus($taxAmount)->toScale(2, RoundingMode::HalfUp),
        ]);
        $revision->setRelation('family', $family);
        $revision->setRelation('client', $client);
        $revision->setRelation('preparer', $preparer);
        $revision->setRelation('reviewer', null);
        $revision->setRelation('lines', $lines);
        $revision->setRelation('customColumns', $columns);

        return $revision;
    }

    private function safeDecimal(mixed $value): BigDecimal
    {
        if (! is_scalar($value) || trim((string) $value) === '') return BigDecimal::zero();

        try {
            return BigDecimal::of((string) $value);
        } catch (\Brick\Math\Exception\MathException) {
            return BigDecimal::zero();
        }
    }
}
