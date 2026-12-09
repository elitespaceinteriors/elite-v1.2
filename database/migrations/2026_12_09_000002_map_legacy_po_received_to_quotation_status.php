<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('quotation_revisions')
            ->where('commercial_status', 'PO Received')
            ->where('review_status', 'approved')
            ->update(['review_status' => 'po_received']);
    }

    public function down(): void
    {
        DB::table('quotation_revisions')
            ->where('commercial_status', 'PO Received')
            ->where('review_status', 'po_received')
            ->update(['review_status' => 'approved']);
    }
};
