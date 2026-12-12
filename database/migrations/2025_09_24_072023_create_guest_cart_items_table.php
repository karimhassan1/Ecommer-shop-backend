<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One line of a visitor's cart, before they sign in.
 *
 * A guest cart is keyed by a token the browser keeps in local storage; the
 * lines point at products, and the whole cart is merged into the user's cart
 * (or discarded) when the visitor signs in.
 *
 * The file name fixes the `gues_cart_items` typo the original migration carried
 * — the table was always created as `guest_cart_items`, only the file name and
 * its old `down()` disagreed with that.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guest_cart_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('guest_cart_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->integer('quantity');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guest_cart_items');
    }
};
