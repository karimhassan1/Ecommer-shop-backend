<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One buyable option of a product, in its final shape.
 *
 *   Clothing -> identified by colour_id + size_id  (from the colours/sizes lists)
 *   Perfume  -> identified by volume_id            (from the volumes list)
 *
 * Each variant owns its price, optional discount, stock, photo gallery and the
 * optional product video, so switching a combination on the product page can
 * swap the price and gallery without touching the product row. Cart lines and
 * order lines point at a variant, which is the unit of stock.
 *
 * Consolidates the original variants migration with the constraint, discount
 * check, video and catalogue-index migrations, so a fresh install creates the
 * table in its final shape in one step:
 *
 *  1. No duplicate combinations per product. A plain composite unique index is
 *     enough on both MySQL and SQLite: rows whose identifying columns are NULL
 *     are treated as distinct, so the perfume index only restricts rows that
 *     actually have a volume, and the clothing index only restricts rows that
 *     actually have a colour.
 *
 *  2. Exactly one default variant per product. A partial ("WHERE is_default")
 *     unique index is Postgres only, so the same guarantee is expressed with a
 *     generated column that is 1 for the default row and NULL otherwise. The
 *     index then allows any number of NULLs but only one default per product.
 *     The column is hidden from the API on the model.
 *
 *  3. A discount is either absent or a real reduction. MySQL and Postgres get
 *     a CHECK constraint as a second line of defence behind
 *     `ProductVariantService`; SQLite cannot add one without rebuilding the
 *     table, so there the rule stays in the model and the service.
 */
return new class extends Migration
{
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        Schema::create('product_variants', function (Blueprint $table) use ($driver) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();

            // Clothing only.
            $table->foreignId('color_id')->nullable()->constrained('colors')->nullOnDelete();
            $table->foreignId('size_id')->nullable()->constrained('sizes')->nullOnDelete();

            // Perfume only.
            $table->foreignId('volume_id')->nullable()->constrained('volumes')->nullOnDelete();

            $table->string('sku')->nullable()->unique();

            $table->decimal('price', 10, 2);

            // null means "no discount". When set it must be below the price.
            $table->decimal('discount_price', 10, 2)->nullable();
            $table->timestamp('discount_starts_at')->nullable();
            $table->timestamp('discount_ends_at')->nullable();

            $table->integer('stock')->default(0);

            // The combination shown when a customer opens the product page.
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);

            // One optional product video per variant. The path is stored
            // exactly like a variant image path: relative to the media disk
            // (Oracle Cloud / S3 in production), so `MediaService::url()`
            // resolves it and `forget()` removes the object when the video is
            // replaced or cleared.
            $table->string('video_url')->nullable();

            // Driver specific expression, both yield 1 for the default row and
            // power the "exactly one default per product" index below.
            $expression = $driver === 'sqlite'
                ? '(case when is_default = 1 then 1 else null end)'
                : 'if(`is_default`, 1, null)';

            $table->unsignedTinyInteger('default_slot')
                ->nullable()
                ->virtualAs($expression);

            $table->timestamps();

            $table->index(['product_id', 'is_active']);

            // The no-duplicate-combination rule.
            $table->unique(['product_id', 'volume_id'], 'uq_perfume_variant');
            $table->unique(['product_id', 'color_id', 'size_id'], 'uq_cloth_variant');

            // One default per product: any number of NULL slots, one 1.
            $table->unique(['product_id', 'default_slot'], 'one_default_per_product');

            // Colour / size / volume chips, the price range and the in-stock
            // switch all ask "an *active* variant of this product matches …".
            $table->index(['color_id', 'is_active'], 'variants_color_active_idx');
            $table->index(['size_id', 'is_active'], 'variants_size_active_idx');
            $table->index(['volume_id', 'is_active'], 'variants_volume_active_idx');

            // "On sale" and the cheapest-price sort.
            $table->index(['is_active', 'discount_price'], 'variants_active_discount_idx');
            $table->index(['is_active', 'price'], 'variants_active_price_idx');
        });

        // SQLite cannot add a CHECK to an existing table; the money rule stays
        // enforced in the model and the service there.
        if ($driver !== 'sqlite') {
            DB::statement(
                'ALTER TABLE product_variants ADD CONSTRAINT chk_variant_discount '
                .'CHECK (discount_price IS NULL OR discount_price < price)'
            );
        }
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver !== 'sqlite') {
            DB::statement('ALTER TABLE product_variants DROP CONSTRAINT chk_variant_discount');
        }

        Schema::dropIfExists('product_variants');
    }
};
