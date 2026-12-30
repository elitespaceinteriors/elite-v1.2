<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Copy of the printed invoice particulars, taken when the bill is submitted.
        Schema::table('ra_bills', fn (Blueprint $table) => $table->json('submitted_particulars')->nullable());
    }

    public function down(): void
    {
        Schema::table('ra_bills', fn (Blueprint $table) => $table->dropColumn('submitted_particulars'));
    }
};
