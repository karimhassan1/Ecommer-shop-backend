<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Brands of the catalogue, in their final shape (the readable `slug` included).
 *
 * The slug is what the admin table shows as a stable identifier and what the
 * storefront filters by (`/?brand=arsh-collection`), so it is unique from the
 * start — the old backfill migration existed only to fill the column on
 * installs that predated it, which a fresh install never has.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->nullable()->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brands');
    }
};
