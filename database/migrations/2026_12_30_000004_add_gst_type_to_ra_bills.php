<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Held per bill so changing a later bill never alters the tax of a submitted one.
        Schema::table('ra_bills', fn (Blueprint $table) => $table->string('gst_type', 12)->default('cgst_sgst'));
    }

    public function down(): void
    {
        Schema::table('ra_bills', fn (Blueprint $table) => $table->dropColumn('gst_type'));
    }
};
