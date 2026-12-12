<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One optional product video per variant.
 *
 * The path is stored exactly like a variant image path: relative to the media
 * disk (Oracle Cloud / S3 in production), so `MediaService::url()` resolves it
 * and `forget()` removes the object when the video is replaced or cleared.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_variants', function (Blueprint $table): void {
            $table->string('video_url')->nullable()->after('is_default');
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table): void {
            $table->dropColumn('video_url');
        });
    }
};
