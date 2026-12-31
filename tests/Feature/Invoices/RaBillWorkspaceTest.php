<?php

namespace Tests\Feature\Invoices;

use App\Livewire\RaBillWorkspace;
use App\Models\Client;
use App\Models\Permission;
use App\Models\PurchaseOrder;
use App\Models\QuotationFamily;
use App\Models\QuotationRevision;
use App\Models\RaBill;
use App\Models\RaBillingItem;
use App\Models\RaMeasurement;
use App\Models\Role;
use App\Models\User;
use App\Services\RaBillingService;
use App\Services\RaBillService;
use App\Services\RaBillSpreadsheetExporter;
use App\Services\RaBillWorkbook;
use App\Support\IndianNumber;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class RaBillWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private const ALL = ['quotations.view_all', 'invoices.view', 'invoices.create', 'invoices.edit', 'invoices.submit', 'invoices.download', 'purchase_orders.amend'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_claims_are_capped_at_the_po_quantity_and_released_by_an_amendment(): void
    {
        [$user, $po, $ra1, $items] = $this->scenario();
        $billing = app(RaBillingService::class);
        $area = $items['Partition']; // 100 SQM @ 50

        $this->measure($user, $ra1, $area, ['count' => '2', 'length' => '15', 'height' => '4']);   // 120
        $this->measure($user, $ra1, $area, ['count' => '-1', 'length' => '2', 'width' => '2.5']);  // -5
        $this->assertFigure($po, $area, $ra1, ['measured' => '115.00', 'claim' => '100.00', 'amount' => '5000.00', 'pending' => '15.00']);
        $this->assertSame(['5000.00', '900.00', '5900.00'], [$ra1->refresh()->subtotal, $ra1->tax_amount, $ra1->total]);

        $ra2 = app(RaBillService::class)->createDraftFromPurchaseOrder($user, $po, 'INV-002', '2026-12-30', true);
        $billing->recordAmendment($user, $ra2, ['item_id' => $area->id, 'ra_bill_id' => $ra2->id, 'quantity' => '10', 'reference' => 'AMD-1']);
        $this->assertFigure($po, $area, $ra1, ['claim' => '100.00', 'limit' => '100.00']);
        $this->assertFigure($po, $area, $ra2, ['limit' => '110.00', 'previous' => '100.00', 'claim' => '10.00', 'cumulative' => '110.00', 'pending' => '5.00']);
        $this->assertSame('100.0000', $area->refresh()->approved_quantity);

        // Reducing RA1 while both are drafts recalculates RA2 as well.
        $billing->updateMeasurement($user, $ra1, RaMeasurement::query()->min('id'), 'count', '1'); // RA1 measured 55
        $this->assertFigure($po, $area, $ra1, ['claim' => '55.00']);
        $this->assertFigure($po, $area, $ra2, ['claim' => '0.00', 'cumulative' => '55.00']);
    }

    public function test_items_use_the_purchase_order_line_entries_without_their_gst(): void
    {
        [$user, $po, $ra1, $items] = $this->scenario();
        $billing = app(RaBillingService::class);
        $this->assertSame(['100.0000', '50.0000'], [$items['Partition']->approved_quantity, $items['Partition']->rate]); // No PO entries: quotation figures.
        $this->measure($user, $ra1, $items['Door'], ['count' => '3']);

        $entry = fn (string $unit, string $quantity, string $rate): array => compact('unit', 'quantity', 'rate');
        $entries = [$entry('Square foot', '80', '59'), $entry('Square foot', '500', '27.88'), $entry('RFT', '200', '12.34'), $entry('Number', '2', '1180'), $entry('Cubic metre', '3', '')];
        $po->forceFill(['po_value' => '1', 'gst_included' => true, 'line_reconciliation' => $entries])->save();
        $this->assertFalse($billing->syncItemsWithPurchaseOrder($po)); // Incomplete entries are not used.

        $entries[4]['rate'] = '100';
        $po->forceFill(['line_reconciliation' => $entries])->save();
        $this->assertTrue($billing->syncItemsWithPurchaseOrder($po));
        $area = $items['Partition']->refresh();
        $this->assertSame(['SFT', '80.0000', '50.0000'], [$area->uom, $area->approved_quantity, $area->rate]);
        $this->assertFigure($po, $items['Door'], $ra1, ['limit' => '2.00', 'claim' => '2.00', 'amount' => '2000.00', 'pending' => '1.00']);
        $this->assertSame(['2000.00', '360.00', '2360.00'], [$ra1->refresh()->subtotal, $ra1->tax_amount, $ra1->total]);
        $this->assertSame('1000.0000', $ra1->items()->where('ra_billing_item_id', $items['Door']->id)->first()->source_snapshot['rate']);
        $this->assertFalse($billing->syncItemsWithPurchaseOrder($po)); // Nothing left to change.

        // A newly billed PO starts from its entries.
        $fresh = $po->replicate()->forceFill(['po_number' => 'PO-2', 'normalized_po_number' => 'PO-2', 'gst_included' => false]);
        $fresh->save();
        app(RaBillService::class)->createDraftFromPurchaseOrder($user, $fresh);
        $door = RaBillingItem::query()->where('purchase_order_id', $fresh->id)->where('title', 'Door')->sole();
        $this->assertSame(['2.0000', '1180.0000'], [$door->approved_quantity, $door->rate]);

        // A submitted bill keeps its figures.
        app(RaBillService::class)->submit($user, $ra1, $ra1->refresh()->lock_version);
        $entries[3]['rate'] = '590';
        $po->refresh()->forceFill(['line_reconciliation' => $entries])->save();
        $this->assertFalse($billing->syncItemsWithPurchaseOrder($po));
        $this->assertSame('1000.0000', $items['Door']->refresh()->rate);
    }

    public function test_the_migration_continues_past_a_po_that_needs_no_change(): void
    {
        [$user, $first] = $this->scenario();
        $second = $first->replicate()->forceFill(['po_number' => 'PO-2', 'normalized_po_number' => 'PO-2']);
        $second->save();
        app(RaBillService::class)->createDraftFromPurchaseOrder($user, $second);
        $second->forceFill(['po_value' => '1', 'gst_included' => false, 'line_reconciliation' => array_fill(0, 5, ['unit' => 'Number', 'quantity' => '7', 'rate' => '9'])])->save();

        (require database_path('migrations/2026_12_31_000001_align_ra_billing_items_with_po_lines.php'))->up();

        $rates = fn (PurchaseOrder $po): array => RaBillingItem::query()->where('purchase_order_id', $po->id)->orderBy('display_order')->pluck('rate')->all();
        $this->assertSame('50.0000', $rates($first)[0]);
        $this->assertSame(array_fill(0, 5, '9.0000'), $rates($second));
    }

    public function test_units_convert_and_later_corrections_produce_a_negative_claim(): void
    {
        [$user, $po, $ra1, $items] = $this->scenario();
        $this->measure($user, $ra1, $items['Film'], ['length' => '3.125', 'height' => '2']);     // 6.25 sqm x 10.76
        $this->measure($user, $ra1, $items['Skirting'], ['count' => '2', 'length' => '5']);      // 10 m x 3.28
        $this->measure($user, $ra1, $items['Door'], ['count' => '3']);
        $this->assertFigure($po, $items['Film'], $ra1, ['measured' => '67.25', 'claim' => '67.25', 'amount' => '1874.93']);
        $this->assertFigure($po, $items['Skirting'], $ra1, ['measured' => '32.80']);
        $this->assertFigure($po, $items['Door'], $ra1, ['claim' => '3.00', 'amount' => '2400.00']);

        $ra2 = app(RaBillService::class)->createDraftFromPurchaseOrder($user, $po);
        $this->measure($user, $ra2, $items['Door'], ['count' => '-1']);
        $this->assertFigure($po, $items['Door'], $ra2, ['claim' => '-1.00', 'amount' => '-800.00', 'cumulative' => '2.00']);
    }

    public function test_an_nt_item_is_billable_only_after_an_amendment(): void
    {
        [$user, $po, $ra1] = $this->scenario();
        $billing = app(RaBillingService::class);
        $extra = $billing->addExtraItem($user, $ra1, ['title' => 'Extra shelf', 'uom' => 'NOS', 'rate' => '250']);
        $this->assertSame('NT1', $extra->item_no);
        $this->measure($user, $ra1, $extra, ['count' => '4']);
        $this->assertFigure($po, $extra, $ra1, ['claim' => '0.00', 'pending' => '4.00']);
        $billing->recordAmendment($user, $ra1, ['item_id' => $extra->id, 'ra_bill_id' => $ra1->id, 'quantity' => '4', 'reference' => 'AMD-NT']);
        $this->assertFigure($po, $extra, $ra1, ['claim' => '4.00', 'amount' => '1000.00', 'pending' => '0.00']);
    }

    public function test_submitted_bills_are_frozen_and_must_be_submitted_in_order(): void
    {
        [$user, $po, $ra1, $items] = $this->scenario();
        $line = $this->measure($user, $ra1, $items['Door'], ['count' => '1']);
        $service = app(RaBillService::class);
        $ra2 = $service->createDraftFromPurchaseOrder($user, $po);
        $this->measure($user, $ra2, $items['Door'], ['count' => '1']);
        $this->assertRejected(fn () => $service->submit($user, $ra2->refresh(), $ra2->lock_version));

        $service->submit($user, $ra1->refresh(), $ra1->lock_version);
        $frozen = $ra1->refresh()->only(['subtotal', 'total', 'lock_version']);
        $billing = app(RaBillingService::class);
        $this->assertRejected(fn () => $billing->updateMeasurement($user, $ra1, $line->id, 'count', '9'));
        $this->assertRejected(fn () => $billing->deleteMeasurement($user, $ra1, $line->id));
        $this->assertRejected(fn () => $billing->recordAmendment($user, $ra2, ['item_id' => $items['Door']->id, 'ra_bill_id' => $ra1->id, 'quantity' => '1', 'reference' => 'X']));
        $this->measure($user, $ra2, $items['Door'], ['count' => '1']);
        $this->assertSame($frozen, $ra1->refresh()->only(['subtotal', 'total', 'lock_version']));
    }

    public function test_writes_and_views_are_authorized_server_side(): void
    {
        [$user, $po, $ra1, $items] = $this->scenario();
        $billing = app(RaBillingService::class);
        $other = $this->userWith(['quotations.view_all', 'invoices.view', 'invoices.edit']); // not the creator
        $this->assertDenied(fn () => $billing->addMeasurement($other, $ra1, $items['Door']->id));
        $this->assertDenied(fn () => $billing->recordAmendment($other, $ra1, ['item_id' => $items['Door']->id, 'ra_bill_id' => $ra1->id, 'quantity' => '1', 'reference' => 'X']));

        $this->actingAs($other)->get("/invoices/{$ra1->id}")->assertOk()->assertDontSee('+ Add measurement line');
        $this->get("/invoices/{$ra1->id}/download/pdf")->assertForbidden();
        // Holding invoices.view does not reveal bills of quotations the user may not see.
        $outsider = $this->userWith(['quotations.view_own', 'invoices.view', 'invoices.download']);
        $this->actingAs($outsider)->get("/invoices/{$ra1->id}")->assertForbidden();
        $this->get("/invoices/{$ra1->id}/download/xlsx")->assertForbidden();
    }

    public function test_the_workspace_edits_live_and_can_undo_a_deletion(): void
    {
        [$user, , $ra1, $items] = $this->scenario();
        $this->actingAs($user);
        $page = Livewire::test(RaBillWorkspace::class, ['raBill' => $ra1])
            ->call('selectItem', $items['Partition']->id)->call('addLine');
        $line = RaMeasurement::query()->sole();
        $page->call('updateLine', $line->id, 'location', 'Lobby')->call('updateLine', $line->id, 'length', '2.345')
            ->call('updateLine', $line->id, 'height', '2')->assertHasNoErrors()->assertSee('4.69')->assertSee('₹234.50');
        $this->assertSame('2345.0000', $line->refresh()->length_mm);
        // The column-resize script would make Livewire rebuild this table and drop the field being typed in.
        $page->assertSeeHtml('<table data-no-column-resize')->assertDontSeeHtml('<table class');
        $page->call('updateLine', $line->id, 'length', '-1')->assertHasErrors('line');
        $page->call('deleteLine', $line->id)->assertSee('Measurement line deleted.')->call('undoDelete')->assertSee('₹234.50');
        $this->assertSame('Lobby', RaMeasurement::query()->sole()->location);

        foreach (array_keys($this->sheets($ra1)) as $tab) $page->set('tab', $tab)->assertSet('tab', $tab)->assertSeeHtml('data-sheet="'.$tab.'"');
        foreach (['bill', 'amendment', 'extra', 'details', 'submit'] as $dialog) $page->call('openDialog', $dialog)->assertSet('dialog', $dialog)->call('closeDialog');
        $page->call('openDialog', 'details')->set('form.client_gstin', 'BAD')->call('saveDialog')->assertHasErrors('client_gstin')
            ->set('form.client_gstin', '36abcde1234f1z5')->set('form.bank_name', 'Synthetic Bank')->call('saveDialog')->assertHasNoErrors()->assertSet('dialog', '')
            ->set('tab', 'Invoice RA1')->assertSee('36ABCDE1234F1Z5')->assertSee('Synthetic Bank');
        $page->call('openDialog', 'bill')->set('form.invoice_number', $ra1->invoice_number)->call('saveDialog')->assertHasErrors('invoice_number')
            ->set('form.invoice_number', 'INV-9')->call('saveDialog')->assertRedirect();
        $this->assertSame(2, RaBill::query()->where('invoice_number', 'INV-9')->sole()->sequence);
    }

    public function test_every_excel_formula_equals_the_value_shown_on_screen(): void
    {
        [$user, $po, $ra1, $items] = $this->scenario();
        $billing = app(RaBillingService::class);
        $this->measure($user, $ra1, $items['Partition'], ['location' => '=1+1', 'count' => '2', 'length' => '15', 'height' => '4']);
        $this->measure($user, $ra1, $items['Film'], ['length' => '3.125', 'height' => '2.111']);
        $this->measure($user, $ra1, $items['Skirting'], ['length' => '7.333']);
        $this->measure($user, $ra1, $items['Concrete'], ['length' => '2', 'width' => '1.5', 'height' => '0.333']);
        $ra2 = app(RaBillService::class)->createDraftFromPurchaseOrder($user, $po);
        $extra = $billing->addExtraItem($user, $ra2, ['title' => 'Extra film', 'uom' => 'SFT', 'rate' => '33.33', 'reference' => 'Old PO']);
        $billing->recordAmendment($user, $ra2, ['item_id' => $items['Partition']->id, 'ra_bill_id' => $ra2->id, 'quantity' => '7.5', 'reference' => 'A1']);
        $billing->recordAmendment($user, $ra2, ['item_id' => $extra->id, 'ra_bill_id' => $ra2->id, 'quantity' => '20', 'reference' => 'A2']);
        $this->measure($user, $ra2, $items['Film'], ['count' => '-1', 'length' => '1', 'height' => '1.05']);
        $this->measure($user, $ra2, $extra, ['length' => '1.777', 'width' => '1.111']);
        $ra3 = app(RaBillService::class)->createDraftFromPurchaseOrder($user, $po);
        $this->measure($user, $ra3, $items['Film'], ['length' => '2', 'height' => '2']);

        foreach ([$ra1, $ra2, $ra3] as $bill) {
            $sheets = $this->sheets($bill);
            $this->assertSame(['Invoice RA'.$bill->sequence, 'Abstract', 'MS', 'NT MS', 'Variation st'], array_keys($sheets));
            $spreadsheet = app(RaBillSpreadsheetExporter::class)->make($sheets);
            $checked = 0;
            foreach ($sheets as $name => $sheet) {
                foreach ($sheet['rows'] as $r => $row) foreach ($row as $c => $cell) {
                    if (! isset($cell[2])) continue;
                    $actual = $spreadsheet->getSheetByName($name)->getCell([$c + 1, $r + 1])->getCalculatedValue();
                    $this->assertEqualsWithDelta((float) $cell[0], (float) $actual, 0.00001, "RA{$bill->sequence} $name r".($r + 1)." c".($c + 1)." ={$cell[2]}");
                    $checked++;
                }
            }
            $this->assertGreaterThan(100, $checked);
            $this->assertSame($bill->refresh()->subtotal, $sheets['Abstract']['total']);
        }
        // A location that looks like a formula stays text.
        $ms = app(RaBillSpreadsheetExporter::class)->make($this->sheets($ra1))->getSheetByName('MS');
        $this->assertSame('=1+1', $ms->getCell('C4')->getValue());
        $this->assertSame('s', $ms->getCell('C4')->getDataType());
    }

    public function test_igst_is_chosen_per_bill_and_never_changes_a_submitted_one(): void
    {
        [$user, $po, $ra1, $items] = $this->scenario();
        $this->measure($user, $ra1, $items['Skirting'], ['length' => '1']); // 3.28 x 12.345 = 40.49
        $this->assertSame(['7.28', '47.77'], [$ra1->refresh()->tax_amount, $ra1->total]); // 2 x 3.64
        app(RaBillService::class)->submit($user, $ra1, $ra1->lock_version);
        $ra2 = app(RaBillService::class)->createDraftFromPurchaseOrder($user, $po);
        $this->measure($user, $ra2, $items['Skirting'], ['length' => '1']);
        $this->actingAs($user);
        Livewire::test(RaBillWorkspace::class, ['raBill' => $ra2])->call('openDialog', 'details')->assertSet('form.gst_type', 'cgst_sgst')
            ->set('form.gst_type', 'none')->call('saveDialog')->assertHasErrors('gst_type')
            ->set('form.gst_type', 'igst')->call('saveDialog')->assertHasNoErrors();
        $this->assertSame(['7.29', '47.78'], [$ra2->refresh()->tax_amount, $ra2->total]);
        $this->assertSame(['cgst_sgst', '47.77'], [$ra1->refresh()->gst_type, $ra1->total]);

        foreach ([[$ra1, ['CGST @ 9%' => 3.64, 'SGST @ 9%' => 3.64, 'Total Amount (Incl. GST)' => 47.77]],
            [$ra2, ['IGST @ 18%' => 7.29, 'Total Amount (Incl. GST)' => 47.78]]] as [$bill, $expected]) {
            $name = 'Invoice RA'.$bill->sequence;
            $sheets = $this->sheets($bill);
            $excel = app(RaBillSpreadsheetExporter::class)->make($sheets)->getSheetByName($name);
            $printed = json_encode($sheets[$name]);
            $this->assertSame($bill->gst_type === 'igst', str_contains($printed, 'IGST @'));
            $this->assertSame($bill->gst_type !== 'igst', str_contains($printed, 'CGST @') && str_contains($printed, 'SGST @'));
            foreach ($sheets[$name]['rows'] as $r => $row) {
                if (! array_key_exists($row[7][0], $expected) || $row[7][1] !== 'bold') continue;
                $this->assertEquals($expected[$row[7][0]], $row[10][0] === '' ? null : (float) $row[10][0]);
                $this->assertEquals($expected[$row[7][0]], $excel->getCell([11, $r + 1])->getCalculatedValue());
                unset($expected[$row[7][0]]);
            }
            $this->assertSame([], $expected);
        }
        $this->assertSame('igst', app(RaBillService::class)->createDraftFromPurchaseOrder($user, $po)->gst_type);
    }

    public function test_a_submitted_invoice_keeps_the_details_it_was_submitted_with(): void
    {
        [$user, $po, $ra1, $items] = $this->scenario();
        $this->measure($user, $ra1, $items['Door'], ['count' => '1']);
        $billing = app(RaBillingService::class);
        $details = fn (RaBill $bill, string $tag): array => array_fill_keys(\App\Models\RaBillingProfile::FIELDS, $tag.' detail')
            + ['invoice_number' => $bill->invoice_number, 'invoice_date' => '2026-12-30'];
        $billing->updateDetails($user, $ra1->refresh(), array_replace($details($ra1, 'Old'), ['client_gstin' => null, 'supplier_gstin' => null]));
        app(RaBillService::class)->submit($user, $ra1->refresh(), $ra1->lock_version);
        $before = $this->sheets($ra1);
        $this->assertStringContainsString('Old detail', json_encode($before['Invoice RA1']));

        $ra2 = app(RaBillService::class)->createDraftFromPurchaseOrder($user, $po);
        $billing->updateDetails($user, $ra2, array_replace($details($ra2, 'New'), ['client_gstin' => '36ABCDE1234F1Z5', 'supplier_gstin' => null]));
        $po->update(['po_number' => 'PO-CHANGED', 'received_date' => '2026-12-15', 'gst_percentage' => '12.00']);
        $ra1->unsetRelation('purchaseOrder');

        $this->assertSame($before, $this->sheets($ra1));
        $draft = json_encode($this->sheets($ra2->refresh())['Invoice RA2']);
        foreach (['New detail', 'PO-CHANGED', '15-12-2026', 'CGST @ 6%'] as $text) $this->assertStringContainsString($text, $draft);
        $this->assertStringNotContainsString('Old detail', $draft);
    }

    public function test_gst_type_follows_the_gstins_and_can_be_overridden(): void
    {
        [$home, $away] = ['36ABCDE1234F1Z5', '29ABCDE1234F1Z5'];
        $this->assertSame('cgst_sgst', RaBillingService::gstTypeFor($home, strtolower($home)));
        $this->assertSame('igst', RaBillingService::gstTypeFor($away, $home));
        $this->assertNull(RaBillingService::gstTypeFor('', $home));
        $this->assertNull(RaBillingService::gstTypeFor('29ABC', $home));

        [$user, $po, $ra1, $items] = $this->scenario();
        $this->measure($user, $ra1, $items['Door'], ['count' => '1']);
        app(RaBillService::class)->submit($user, $ra1->refresh(), $ra1->lock_version);
        $ra2 = app(RaBillService::class)->createDraftFromPurchaseOrder($user, $po);
        $ra3 = app(RaBillService::class)->createDraftFromPurchaseOrder($user, $po);
        $types = fn (): array => RaBill::query()->where('purchase_order_id', $po->id)->orderBy('sequence')->pluck('gst_type')->all();
        $this->actingAs($user);
        $page = Livewire::test(RaBillWorkspace::class, ['raBill' => $ra2])->call('openDialog', 'details')
            ->set('form.supplier_gstin', $home)->assertSet('form.gst_type', 'cgst_sgst')
            ->set('form.client_gstin', $away)->assertSet('form.gst_type', 'igst')->assertSee('Client state 29, supplier state 36: IGST.')
            ->call('saveDialog')->assertHasNoErrors();
        $this->assertSame(['cgst_sgst', 'igst', 'igst'], $types());

        // An override stays on its own bill and survives later saves with unchanged GSTINs.
        $page->call('openDialog', 'details')->set('form.gst_type', 'cgst_sgst')->assertSee('You have chosen a different type')->call('saveDialog');
        $page->call('openDialog', 'details')->assertSet('form.gst_type', 'cgst_sgst')->set('form.vendor_code', 'V1')->call('saveDialog');
        $this->assertSame(['cgst_sgst', 'cgst_sgst', 'igst'], $types());
        $page->call('openDialog', 'details')->set('form.client_gstin', $home)->call('saveDialog');
        $this->assertSame(['cgst_sgst', 'cgst_sgst', 'cgst_sgst'], $types());
    }

    public function test_the_first_bill_takes_its_gst_type_from_the_client_record(): void
    {
        \App\Models\SystemSetting::query()->updateOrCreate(['key' => 'company.gstin'], ['value' => '36ABCDE1234F1Z5', 'value_type' => 'string', 'is_encrypted' => false]);
        \Illuminate\Support\Facades\Cache::flush();
        [, , $bill] = $this->scenario('29ABCDE1234F1Z5');
        $this->assertSame('igst', $bill->gst_type);
    }

    public function test_downloads_return_excel_and_mixed_size_pdf(): void
    {
        [$user, , $ra1, $items] = $this->scenario();
        $this->measure($user, $ra1, $items['Door'], ['count' => '1']);
        $this->actingAs($user);
        $this->assertStringStartsWith('PK', $this->get("/invoices/{$ra1->id}/download/xlsx")->assertOk()->streamedContent());
        $pdf = $this->get("/invoices/{$ra1->id}/download/pdf")->assertOk()->getContent();
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertSame(1, preg_match_all('/MediaBox \[0\.000 0\.000 595\.280 841\.890\]/', $pdf));
        $this->get("/invoices/{$ra1->id}/download/pdf?sheet=Abstract")->assertOk();
        $this->get("/invoices/{$ra1->id}/download/pdf?sheet=Nope")->assertNotFound();
        $this->get("/invoices/{$ra1->id}/download/csv")->assertNotFound();
    }

    public function test_indian_number_formatting(): void
    {
        $this->assertSame('12,34,567.5', IndianNumber::format('1234567.50'));
        $this->assertSame('-1,00,000', IndianNumber::format('-100000'));
        $this->assertSame('₹999.00', IndianNumber::money('999'));
        $this->assertSame('Twelve Lakh Thirty Four Thousand Five Hundred Sixty Seven Rupees and Five Paise Only', IndianNumber::words('1234567.05'));
        $this->assertSame('Zero Rupees Only', IndianNumber::words('0'));
    }

    // --- helpers --------------------------------------------------------------

    /** @return array{0: User, 1: PurchaseOrder, 2: RaBill, 3: \Illuminate\Support\Collection<string, RaBillingItem>} */
    private function scenario(?string $clientGstin = null): array
    {
        $user = $this->userWith(self::ALL);
        $client = Client::query()->create(['company_name' => 'Synthetic Client', 'gstin' => $clientGstin, 'is_active' => true]);
        $family = QuotationFamily::query()->create(['quotation_number' => 'Q-'.uniqid(), 'client_id' => $client->id, 'created_by' => $user->id]);
        $revision = QuotationRevision::query()->create([
            'quotation_family_id' => $family->id, 'revision_number' => 1, 'client_id' => $client->id, 'project_name' => 'Synthetic Fit-out',
            'location' => 'Site', 'review_status' => 'approved', 'commercial_status' => 'Submitted', 'prepared_by' => $user->id,
            'subtotal' => '0', 'tax_amount' => '0', 'grand_total' => '0',
        ]);
        $line = fn (string $title, string $unit, string $quantity, string $rate): array => ['item_code' => 'S-'.$title, 'title' => $title, 'description' => 'Synthetic '.$title, 'unit' => $unit, 'quantity' => $quantity, 'selling_rate' => $rate];
        $po = PurchaseOrder::query()->create([
            'client_id' => $client->id, 'quotation_revision_id' => $revision->id, 'po_number' => 'PO-1', 'normalized_po_number' => 'PO-1',
            'received_date' => '2026-12-01', 'recorded_by' => $user->id, 'status' => 'approved', 'gst_percentage' => '18.00',
            'commercial_snapshot' => ['quotation_number' => 'Q-1', 'project_name' => 'Synthetic Fit-out', 'location' => 'Site', 'lines' => [
                $line('Partition', 'Square metre', '100', '50'), $line('Film', 'Square foot', '500', '27.88'), $line('Skirting', 'RFT', '200', '12.345'),
                $line('Door', 'Number', '5', '800'), $line('Concrete', 'Cubic metre', '3', '999.99'),
            ]],
        ]);
        $bill = app(RaBillService::class)->createDraftFromPurchaseOrder($user, $po);

        return [$user, $po, $bill, RaBillingItem::query()->get()->keyBy('title')];
    }

    private function measure(User $user, RaBill $bill, RaBillingItem $item, array $values): RaMeasurement
    {
        $line = app(RaBillingService::class)->addMeasurement($user, $bill, $item->id);
        foreach ($values as $field => $value) app(RaBillingService::class)->updateMeasurement($user, $bill, $line->id, $field, $value);

        return $line->refresh();
    }

    private function sheets(RaBill $bill): array
    {
        return app(RaBillWorkbook::class)->build(app(RaBillingService::class)->context($bill->purchaseOrder), $bill->refresh());
    }

    private function assertFigure(PurchaseOrder $po, RaBillingItem $item, RaBill $bill, array $expected): void
    {
        $actual = app(RaBillingService::class)->context($po)['figures'][$item->id][$bill->id];
        $this->assertSame($expected, array_replace($expected, array_intersect_key($actual, $expected)));
    }

    private function assertRejected(callable $callback): void
    {
        $this->assertThrows($callback, ValidationException::class);
    }

    private function assertDenied(callable $callback): void
    {
        $this->assertThrows($callback, AuthorizationException::class);
    }

    private function userWith(array $keys): User
    {
        $suffix = uniqid();
        $role = Role::query()->create(['name' => 'Test '.$suffix, 'slug' => 'test-'.$suffix, 'is_super_admin' => false]);
        $role->permissions()->attach(Permission::query()->whereIn('key', $keys)->pluck('id'));
        $user = User::factory()->create(['status' => 'active', 'entra_tenant_id' => '11111111-1111-4111-8111-111111111111', 'entra_object_id' => fake()->uuid()]);
        $user->roles()->attach($role->id);

        return $user;
    }
}
