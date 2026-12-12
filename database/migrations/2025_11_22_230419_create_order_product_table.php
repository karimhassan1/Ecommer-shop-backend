<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One line of an order, in its final shape.
 *
 * The line freezes what a customer actually bought: the variant they chose, the
 * labels ("Black" + "M", "30 ml") and the product's name, type and SKU as they
 * were at checkout, plus the list price and the money taken off it. Renaming a
 * product, changing a price, running a discount or deleting a variant can
 * therefore never rewrite history — the order page, the invoice mail and the
 * seller's packing list always describe the sale as it happened.
 *
 * Consolidates the original pivot migration with the later price-type,
 * variant-reference and snapshot migrations. The table has no timestamps: an
 * order line lives inside its order (`OrderItem::$timestamps = false`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_product', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('product_variant_id')
                ->nullable()
                ->constrained('product_variants')
                ->nullOnDelete();

            // Snapshots taken at checkout.
            $table->string('product_name')->nullable();
            $table->string('product_type')->nullable();
            $table->string('sku')->nullable();
            $table->string('color_name')->nullable();
            $table->string('size_label')->nullable();

            $table->integer('quantity');

            // The money: `price` is what the customer actually paid per unit,
            // next to the list price it was taken from and the amount off.
            $table->decimal('price', 10, 2);
            $table->decimal('list_price', 10, 2)->nullable();
            $table->decimal('discount_amount', 10, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_product');
    }
};
