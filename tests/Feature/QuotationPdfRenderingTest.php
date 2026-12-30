<?php

namespace Tests\Feature;

use App\Models\QuotationCustomColumn;
use App\Models\QuotationCustomValue;
use App\Models\QuotationFamily;
use App\Models\QuotationLine;
use App\Models\QuotationRevision;
use App\Services\PrivateImagePreparationService;
use App\Services\QuotationExportPresenter;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

class QuotationPdfRenderingTest extends TestCase
{
    #[RunInSeparateProcess]
    public function test_short_and_long_quotations_render_as_pdf_with_repeated_headers(): void
    {
        $short = $this->render($this->revisionWithLines(2));
        $long = $this->render($this->revisionWithLines(140));

        self::assertStringStartsWith('%PDF-', $short);
        self::assertStringStartsWith('%PDF-', $long);
        self::assertGreaterThan(strlen($short), strlen($long));
        $template = file_get_contents(resource_path('views/quotations/pdf.blade.php'));
        self::assertIsString($template);
        self::assertStringContainsString('thead{display:table-header-group;}', preg_replace('/\s+/', '', $template));
    }

    #[RunInSeparateProcess]
    public function test_pdf_supports_custom_text_and_private_custom_image_data(): void
    {
        $revision = $this->revisionWithLines(1, true);
        $line = $revision->lines->first();
        $image = imagecreatetruecolor(8, 8);
        ob_start();
        imagejpeg($image, null, 80);
        $imageBytes = ob_get_clean();
        imagedestroy($image);
        $line->customValues->last()->setAttribute('image_data_uri', 'data:image/jpeg;base64,'.base64_encode($imageBytes));
        $html = view('quotations.pdf', ['revision' => $revision, 'export' => app(QuotationExportPresenter::class)->present($revision)])->render();
        self::assertStringContainsString('Synthetic finish note', $html);
        self::assertStringContainsString('data:image/jpeg;base64,', $html);
        self::assertStringStartsWith('%PDF-', $this->render($revision));
    }

    #[RunInSeparateProcess]
    public function test_uploaded_custom_image_is_reencoded_and_resized(): void
    {
        self::assertTrue(extension_loaded('gd'), 'GD must be enabled in the configured PHP runtime.');
        $image = imagecreatetruecolor(2200, 1100);
        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        imagedestroy($image);
        $file = UploadedFile::fake()->createWithContent('catalog.png', $png);

        $prepared = app(PrivateImagePreparationService::class)->prepare($file);
        $details = getimagesizefromstring($prepared);
        self::assertSame('image/jpeg', $details['mime']);
        self::assertSame(1600, $details[0]);
        self::assertSame(800, $details[1]);
    }

    private function render(QuotationRevision $revision): string
    {
        $pdf = Pdf::loadView('quotations.pdf', ['revision' => $revision, 'export' => app(QuotationExportPresenter::class)->present($revision)])->setPaper('a4', 'portrait');
        $pdf->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
        $output = $pdf->output();
        unset($pdf);
        gc_collect_cycles();
        return $output;
    }

    private function revisionWithLines(int $count, bool $withCustom = false): QuotationRevision
    {
        $family = new QuotationFamily(['quotation_number' => 'QT-26-27-001']);
        $revision = new QuotationRevision([
            'revision_number' => 0,
            'client_snapshot' => ['company_name' => 'Synthetic Client Ltd', 'billing_address' => 'Synthetic billing address', 'gstin' => ''],
            'project_name' => 'Synthetic project', 'location' => 'Synthetic location', 'subject' => 'Long quotation rendering test',
            'quotation_date' => now()->toDateString(), 'tax_percent' => '18.0000', 'subtotal' => '14000.00',
            'tax_amount' => '2520.00', 'grand_total' => '16520.00', 'has_unapproved_rates' => true,
        ]);
        $revision->setRelation('family', $family);
        $customColumns = [];
        if ($withCustom) {
            $text = new QuotationCustomColumn(['label' => 'Finish note', 'value_type' => 'text', 'display_order' => 1]);
            $text->setAttribute('id', 1);
            $image = new QuotationCustomColumn(['label' => 'Finish photo', 'value_type' => 'image', 'display_order' => 2]);
            $image->setAttribute('id', 2);
            $customColumns = [$text, $image];
        }
        $revision->setRelation('customColumns', collect($customColumns));

        $lines = [];
        for ($i = 1; $i <= $count; $i++) {
            $line = new QuotationLine([
                'display_order' => $i, 'item_code' => 'SYN-'.str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                'title' => 'Synthetic BOQ line '.$i, 'description' => str_repeat('Synthetic long description and specification for pagination. ', $count > 10 ? 2 : 1),
                'unit_name' => 'No.', 'quantity' => '1.0000', 'selling_rate' => '100.0000', 'amount' => '100.00',
                'rate_approval_status' => 'pending',
            ]);
            if ($withCustom && $i === 1) {
                $textValue = new QuotationCustomValue(['quotation_custom_column_id' => 1, 'text_value' => 'Synthetic finish note']);
                $imageValue = new QuotationCustomValue(['quotation_custom_column_id' => 2, 'private_image_path' => 'private/synthetic-image.jpg']);
                $line->setRelation('customValues', collect([$textValue, $imageValue]));
            } else {
                $line->setRelation('customValues', collect());
            }
            $lines[] = $line;
        }
        $revision->setRelation('lines', collect($lines));
        return $revision;
    }
}
