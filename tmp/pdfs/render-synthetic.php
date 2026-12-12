<?php
if (!function_exists('mime_content_type')) { function mime_content_type($file) { $image = @getimagesize($file); return $image['mime'] ?? 'application/octet-stream'; } }
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\QuotationCustomColumn;
use App\Models\QuotationCustomValue;
use App\Models\QuotationFamily;
use App\Models\QuotationLine;
use App\Models\QuotationRevision;
use App\Models\User;
use App\Services\QuotationSpreadsheetExporter;
use Barryvdh\DomPDF\Facade\Pdf;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

$column = new QuotationCustomColumn(['label' => 'Delivery notes', 'value_type' => 'text']);
$column->setAttribute('id', 101);
 = new QuotationCustomColumn(['label' => 'Image proof', 'value_type' => 'image']);
->setAttribute('id', 102);
 = collect([, ]);
 = 'private/quotation-drafts/synthetic-export/image.jpeg';
Illuminate\Support\Facades\Storage::disk('local')->put(, file_get_contents(public_path('images/elite-space-interiors-logo.jpeg')));
$categories = [];
$allLines = [];
$lineNo = 0;
foreach ([['Civil Works', 3, 210], ['Plumbing & Sanitary', 2, 100]] as [$categoryName, $count, $descriptionLength]) {
  $items = [];
  for ($i = 0; $i < $count; $i++) {
    $lineNo++;
    $line = new QuotationLine(['title' => 'Synthetic item '.$lineNo, 'description' => str_repeat('Synthetic layout text for checking wrapped specification and page breaks. ', (int) ceil($descriptionLength / 70)), 'category_name' => $categoryName, 'category_description' => $categoryName.' synthetic category details for export layout.', 'unit_name' => 'Number', 'quantity' => '1.00', 'selling_rate' => '100.00', 'amount' => '100.00']);
    $value = new QuotationCustomValue(['quotation_custom_column_id' => 101, 'text_value' => 'Delivery confirmed']);
    $line->setRelation('customValues', collect([$value]));
    $allLines[] = $line;
    $items[] = ['index' => str_pad((string) $lineNo, 2, '0', STR_PAD_LEFT), 'title' => $line->title, 'description' => $line->description, 'unit' => 'Number', 'qty' => '1.00', 'rate' => '100.00', 'amount' => '100.00', 'numeric_qty' => 1, 'numeric_rate' => 100, 'numeric_amount' => 100, 'line' => $line];
  }
  $categories[] = ['name' => $categoryName, 'description' => $categoryName.' synthetic category details for export layout.', 'item_count' => $count, 'subtotal' => number_format($count * 100, 2, '.', ','), 'numeric_subtotal' => $count * 100, 'items' => $items];
}
$revision = new QuotationRevision(['revision_number' => 0, 'client_snapshot' => ['company_name' => 'Synthetic Client'], 'quotation_date' => '2026-12-12', 'subtotal' => '500.00', 'tax_percent' => '0.00', 'tax_amount' => '0.00', 'grand_total' => '500.00']);
$revision->setRelation('family', new QuotationFamily(['quotation_number' => 'SYNTHETIC']));
$revision->setRelation('client', null);
$revision->setRelation('preparer', new User(['name' => 'Synthetic User']));
$revision->setRelation('reviewer', null);
$revision->setRelation('lines', collect($allLines));
$revision->setRelation('customColumns', $columns);
$export = ['company' => ['name' => 'Elite Space Interiors', 'address' => null, 'phone' => null, 'email' => null, 'website' => null, 'gstin' => null], 'quotationNumber' => 'SYNTHETIC-R0', 'issuedAt' => '12 Dec 2026', 'client' => ['name' => 'Synthetic Client', 'gstin' => null, 'address' => null, 'project' => null, 'location' => null, 'subject' => null, 'reference' => null], 'preparedBy' => ['name' => 'Synthetic User', 'phone' => null, 'email' => null], 'reviewedBy' => ['name' => 'Not reviewed', 'phone' => null, 'email' => null], 'categories' => $categories, 'subtotal' => '500.00', 'taxPercent' => '0.00', 'taxAmount' => '0.00', 'grandTotal' => '500.00', 'numericSubtotal' => 500, 'numericTaxAmount' => 0, 'numericGrandTotal' => 500, 'terms' => null, 'termsItems' => [], 'inclusions' => null, 'exclusions' => null];
$pdf = Pdf::loadView('quotations.pdf', ['revision' => $revision, 'export' => $export])->setPaper('a4', 'portrait');
$pdf->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
file_put_contents(__DIR__.'/synthetic-export.pdf', $pdf->output());
file_put_contents(__DIR__.'/synthetic-export.doc', view('quotations.doc', ['revision' => $revision, 'export' => $export])->render());
$spreadsheet = app(QuotationSpreadsheetExporter::class)->make($revision, $export);
(new Xlsx($spreadsheet))->save(__DIR__.'/synthetic-export.xlsx');


