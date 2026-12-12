<?php
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\QuotationFamily;
use App\Models\QuotationLine;
use App\Models\QuotationRevision;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
$categories = [];
$lines = [];
$number = 0;
foreach ([['Civil Works', 7], ['Plumbing & Sanitary', 2]] as [$name, $count]) {
    $items = [];
    for ($i = 0; $i < $count; $i++) {
        $number++;
        $description = str_repeat('Synthetic page-break content checks wrap alignment and page flow. ', 22);
        $line = new QuotationLine(['title' => 'Synthetic item '.$number, 'description' => $description, 'category_name' => $name, 'category_description' => 'Synthetic category description for the page boundary review.', 'unit_name' => 'Number', 'quantity' => '1.00', 'selling_rate' => '100.00', 'amount' => '100.00']);
        $line->setRelation('customValues', collect());
        $lines[] = $line;
        $items[] = ['index' => str_pad((string) $number, 2, '0', STR_PAD_LEFT), 'title' => $line->title, 'description' => $line->description, 'unit' => 'Number', 'qty' => '1.00', 'rate' => '100.00', 'amount' => '100.00', 'line' => $line];
    }
    $categories[] = ['name' => $name, 'description' => 'Synthetic category description for the page boundary review.', 'item_count' => $count, 'subtotal' => number_format($count * 100, 2, '.', ','), 'items' => $items];
}
$revision = new QuotationRevision(['revision_number' => 0, 'client_snapshot' => ['company_name' => 'Synthetic Client'], 'quotation_date' => '2026-12-12', 'subtotal' => '900.00', 'tax_percent' => '0.00', 'tax_amount' => '0.00', 'grand_total' => '900.00']);
$revision->setRelation('family', new QuotationFamily(['quotation_number' => 'SYNTHETIC']));
$revision->setRelation('client', null);
$revision->setRelation('preparer', new User(['name' => 'Synthetic User']));
$revision->setRelation('reviewer', null);
$revision->setRelation('lines', collect($lines));
$revision->setRelation('customColumns', collect());
$export = ['company' => ['name' => 'Elite Space Interiors', 'address' => null, 'phone' => null, 'email' => null, 'website' => null, 'gstin' => null], 'quotationNumber' => 'SYNTHETIC-R0', 'issuedAt' => '12 Dec 2026', 'client' => ['name' => 'Synthetic Client', 'gstin' => null, 'address' => null, 'project' => null, 'location' => null, 'subject' => null, 'reference' => null], 'preparedBy' => ['name' => 'Synthetic User', 'phone' => null, 'email' => null], 'reviewedBy' => ['name' => 'Not reviewed', 'phone' => null, 'email' => null], 'categories' => $categories, 'subtotal' => '900.00', 'taxPercent' => '0.00', 'taxAmount' => '0.00', 'grandTotal' => '900.00', 'termsItems' => [], 'inclusions' => null, 'exclusions' => null];
$pdf = Pdf::loadView('quotations.pdf', ['revision' => $revision, 'export' => $export])->setPaper('a4', 'portrait');
$pdf->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
file_put_contents(__DIR__.'/page-break-synthetic.pdf', $pdf->output());
