<?php

use App\Models\PurchaseOrder;
use App\Models\RaBillingProfile;
use App\Services\RaBillingService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** RA billing items used to copy the quotation's unit, quantity and rate. Unsubmitted ones now follow the PO entries. */
    public function up(): void
    {
        $billing = app(RaBillingService::class);
        // A plain loop: Collection::each() would stop at the first PO that needs no change (false).
        foreach (PurchaseOrder::query()->whereIn('id', RaBillingProfile::query()->select('purchase_order_id'))->orderBy('id')->get() as $po) {
            $billing->syncItemsWithPurchaseOrder($po);
        }
    }

    /** The earlier figures are kept in the audit log; they are not restored automatically. */
    public function down(): void {}
};
