<?php
if (!defined('FILEINFO_MIME_TYPE')) define('FILEINFO_MIME_TYPE', 0);
if (!class_exists('finfo')) { class finfo { public function __construct(...$args) {} public function file($path, ...$args) { $image = @getimagesize($path); return $image['mime'] ?? 'application/octet-stream'; } public function buffer($data, ...$args) { $image = @getimagesizefromstring($data); return $image['mime'] ?? 'application/octet-stream'; } } }
if (!function_exists('mime_content_type')) { function mime_content_type($file) { $image = @getimagesize($file); return $image['mime'] ?? 'application/octet-stream'; } }
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\QuotationCustomColumn;
use App\Models\QuotationCustomValue;
use App\Models\QuotationFamily;
use App\Models\QuotationLine;
use App\Models\QuotationRevision;
use App\Services\QuotationSpreadsheetExporter;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
$path = 'private/quotation-drafts/synthetic-export-check/image.jpeg';
Storage::disk('local')->put($path, file_get_contents(public_path('images/elite-space-interiors-logo.jpeg')));
$column = new QuotationCustomColumn(['label' => 'Image proof', 'value_type' => 'image']); $column->setAttribute('id', 8);
$value = new QuotationCustomValue(['quotation_custom_column_id' => 8, 'private_image_path' => $path]); $value->setAttribute('image_url', 'https://local.elitespaceinteriors.com/quotations/1/images/8');
$line = new QuotationLine(['title' => 'Synthetic item', 'description' => 'Synthetic export check', 'category_name' => 'Civil Works', 'category_description' => null, 'unit_name' => 'Number', 'quantity' => '1.00', 'selling_rate' => '100.00', 'amount' => '100.00']); $line->setRelation('customValues', collect([$value]));
$revision = new QuotationRevision(['revision_number' => 0, 'subtotal' => '100', 'tax_percent' => '0', 'tax_amount' => '0', 'grand_total' => '100']); $revision->setRelation('family', new QuotationFamily(['quotation_number' => 'SYNTHETIC'])); $revision->setRelation('customColumns', collect([$column]));
$categories = [['name' => 'Civil Works', 'description' => null, 'item_count' => 1, 'subtotal' => '100.00', 'numeric_subtotal' => 100, 'items' => [['index' => '01', 'title' => 'Synthetic item', 'description' => 'Synthetic export check', 'unit' => 'Number', 'qty' => '1.00', 'rate' => '100.00', 'amount' => '100.00', 'numeric_qty' => 1, 'numeric_rate' => 100, 'numeric_amount' => 100, 'line' => $line]]]];
$export = ['company' => ['name' => 'Elite Space Interiors', 'address' => null, 'phone' => null, 'email' => null, 'website' => null, 'gstin' => null], 'quotationNumber' => 'SYNTHETIC-R0', 'issuedAt' => '12 Dec 2026', 'client' => ['name' => 'Synthetic Client', 'gstin' => null, 'address' => null, 'project' => null, 'location' => null, 'subject' => null, 'reference' => null], 'preparedBy' => ['name' => 'Synthetic User', 'phone' => null, 'email' => null], 'reviewedBy' => ['name' => 'Not reviewed', 'phone' => null, 'email' => null], 'categories' => $categories, 'subtotal' => '100.00', 'taxPercent' => '0.00', 'taxAmount' => '0.00', 'grandTotal' => '100.00', 'numericSubtotal' => 100, 'numericTaxAmount' => 0, 'numericGrandTotal' => 100, 'terms' => null, 'termsItems' => [], 'inclusions' => null, 'exclusions' => null];
$book = app(QuotationSpreadsheetExporter::class)->make($revision, $export); (new Xlsx($book))->save(__DIR__.'/synthetic-image-link.xlsx');
$loaded = PhpOffice\PhpSpreadsheet\IOFactory::load(__DIR__.'/synthetic-image-link.xlsx'); $sheet = $loaded->getActiveSheet();
echo 'Spec width '.$sheet->getColumnDimension('B')->getWidth().'; image link '.$sheet->getCell('G19')->getHyperlink()->getUrl().'; embedded drawings '.$sheet->getDrawingCollection()->count().PHP_EOL;


