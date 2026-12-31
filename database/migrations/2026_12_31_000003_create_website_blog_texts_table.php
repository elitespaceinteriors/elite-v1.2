<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // The website API does not return post text, so the text last saved from here is kept for reopening drafts.
        Schema::create('website_blog_texts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('post_id')->unique();
            $table->longText('content');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_blog_texts');
    }
};
