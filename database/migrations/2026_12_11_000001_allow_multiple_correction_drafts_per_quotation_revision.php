<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotation_drafts', function (Blueprint $table): void {
            // A returned quotation may be corrected more than once without
            // creating a new numbered revision. Each correction draft points
            // back to the same quotation_revisions row.
            $table->index('committed_revision_id', 'quotation_drafts_committed_revision_lookup_idx');
            $table->dropUnique('quotation_drafts_committed_revision_id_unique');
        });
    }

    public function down(): void
    {
        $hasRepeatedLinks = DB::table('quotation_drafts')
            ->select('committed_revision_id')
            ->whereNotNull('committed_revision_id')
            ->groupBy('committed_revision_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasRepeatedLinks) {
            throw new RuntimeException('Cannot restore unique correction-draft links while multiple drafts point to the same quotation revision.');
        }

        Schema::table('quotation_drafts', function (Blueprint $table): void {
            $table->dropIndex('quotation_drafts_committed_revision_lookup_idx');
            $table->unique('committed_revision_id', 'quotation_drafts_committed_revision_id_unique');
        });
    }
};
