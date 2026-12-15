<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One checkout, in its final shape.
 *
 * The order freezes the customer's address, the money (its components as well
 * as the total, so a later price or shipping change cannot rewrite history) and
 * the fulfilment state.
 *
 * Consolidates the original orders migration with every later "add column"
 * migration — tracking, the shipping breakdown, the payment fields — and the
 * column fixes (money as decimals, a free-form optional postal code), so a
 * fresh install creates the table in its final shape in one step.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();

            // Nullable: a guest who checks out without an account places an
            // order with no user at all — their name, phone and email are
            // typed on the checkout page and live on the order itself.
            // Deleting an account keeps its orders and detaches the link.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            // The delivery address as typed at checkout. The postal code is a
            // free-form optional string: some codes have leading zeros and many
            // addresses in Pakistan have none at all.
            $table->string('name')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('province');
            $table->string('city');
            $table->string('street');
            $table->string('postal_code', 10)->nullable();
            $table->text('notes')->nullable();

            // Money: the components and the total, all decimals so line totals
            // keep their cents. `total_amount` is what the customer paid;
            // subtotal + shipping + cod fee must agree with it.
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('shipping_amount', 12, 2)->default(0);
            $table->decimal('cod_fee', 12, 2)->default(0);
            $table->decimal('total_amount', 12, 2)->default(0);

            // pending | on-way | recieve (the storefront's wording, kept).
            $table->enum('status', ['pending', 'on-way', 'recieve'])->default('pending');

            // Courier booking: who carries the parcel and their tracking id,
            // with the two milestones the admin panel sets.
            $table->string('courier')->nullable();
            $table->string('tracking_number')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();

            // How the customer pays: the method (cod | bank_transfer | …) and
            // whether the money has arrived (unpaid | paid | refunded).
            $table->string('payment_method')->default('cod');
            $table->string('payment_status')->default('unpaid');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
