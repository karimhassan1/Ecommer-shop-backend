<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the queries the storefront actually runs.
 *
 * The catalogue has grown into "every listing is a filter over products joined
 * to their variants": a facet chip, a price ceiling, an in-stock switch and the
 * default newest-first sort all narrow the same two tables. Without matching
 * indexes each of those becomes a full scan of `products` and a correlated
 * subquery over `product_variants`, so the shop slows down linearly as the
 * catalogue grows — which is exactly the reliability problem this fixes.
 *
 * Only additive indexes are created (no column or index is touched), and every
 * one of them mirrors a predicate in
 * `App\GraphQL\Queries\BrowseProducts::buildQuery` or `ShopFilters`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // The default listing: `where is_active = 1 order by created_at desc`.
            $table->index(['is_active', 'created_at'], 'products_active_recent_idx');

            // Season / fabric-quality chips on the *mixed* listing (no type in
            // the URL), where the existing ['type', …] indexes cannot help.
            $table->index(['is_active', 'season'], 'products_active_season_idx');
            $table->index(['is_active', 'fabric_quality'], 'products_active_quality_idx');

            // The "Men's / Women's / Unisex" tabs on the mixed listing.
            $table->index(['is_active', 'audience'], 'products_active_audience_idx');
        });

        Schema::table('product_variants', function (Blueprint $table) {
            // Colour / size / volume chips, the price range and the in-stock
            // switch all ask "an *active* variant of this product matches …".
            $table->index(['color_id', 'is_active'], 'variants_color_active_idx');
            $table->index(['size_id', 'is_active'], 'variants_size_active_idx');
            $table->index(['volume_id', 'is_active'], 'variants_volume_active_idx');

            // "On sale" and the cheapest-price sort.
            $table->index(['is_active', 'discount_price'], 'variants_active_discount_idx');
            $table->index(['is_active', 'price'], 'variants_active_price_idx');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('products_active_recent_idx');
            $table->dropIndex('products_active_season_idx');
            $table->dropIndex('products_active_quality_idx');
            $table->dropIndex('products_active_audience_idx');
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropIndex('variants_color_active_idx');
            $table->dropIndex('variants_size_active_idx');
            $table->dropIndex('variants_volume_active_idx');
            $table->dropIndex('variants_active_discount_idx');
            $table->dropIndex('variants_active_price_idx');
        });
    }
};
