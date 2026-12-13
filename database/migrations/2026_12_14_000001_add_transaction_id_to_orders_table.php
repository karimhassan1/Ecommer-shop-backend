<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The customer's proof that the shipping charge (or a transfer) has been paid.
 *
 * The shop hands a parcel to the courier only after the shipping charge is
 * paid, so the customer can quote the EasyPaisa / JazzCash / bank transaction
 * id here; the shop matches it against their statement before dispatching.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('transaction_id')->nullable()->after('payment_status');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('transaction_id');
        });
    }
};
