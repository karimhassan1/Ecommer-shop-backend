<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The catalog product, in its final shape.
 *
 * A product deliberately carries **no price and no image**: both live on its
 * variants. It only describes what the item is — its type, name, description
 * and, for clothing, the fabric and fit copy shown on the product page — plus
 * the attributes the storefront filter narrows a listing by.
 *
 * Consolidates the original products migration with every later "add column"
 * migration (seller, audience, featured flag, filter attributes) and the
 * catalogue index migration, so a fresh install creates the table in its final
 * shape in one step.
 *
 * LaraQL introspects the live table when it builds the GraphQL schema, so any
 * column kept here becomes an API field. That is why everything that belongs to
 * a variant (price, discount, stock, photos, video) is *not* defined here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();

            // "clothing" (colour + size variants) or "perfume" (volume variants).
            $table->enum('type', ['clothing', 'perfume'])->default('clothing');

            // The seller account that owns the listing; NULL means the shop
            // itself sells it. Clearing the seller never destroys the row.
            $table->foreignId('seller_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            // Who the piece is merchandised for ("Men's / Women's / Unisex").
            // Defaulting to unisex keeps every listing reachable.
            $table->string('audience')->default('unisex');

            $table->string('name');
            $table->text('description')->nullable();

            // Clothing only: the two detail blocks shown under the gallery.
            $table->text('fabric')->nullable();
            $table->text('fit_details')->nullable();

            // The browsable "Fabric Type" facet (a managed record, clothing
            // only) plus the season and the quality grade. All three are
            // nullable: perfume carries none of them.
            $table->foreignId('fabric_type_id')
                ->nullable()
                ->constrained('fabric_types')
                ->nullOnDelete();
            $table->string('season')->nullable();
            $table->string('fabric_quality')->nullable();

            $table->boolean('is_active')->default(true);

            // "Show on the home page" switch. Purely merchandising: it never
            // affects whether a product can be found or bought, which is what
            // `is_active` decides — hence the separate column.
            $table->boolean('is_featured')->default(false);

            // Denormalised review aggregates, read on every product card.
            $table->decimal('rating_average', 3, 2)->default(0);
            $table->unsignedInteger('rating_count')->default(0);

            $table->timestamps();

            // The type tabs of the catalogue.
            $table->index(['type', 'is_active']);
            $table->index(['type', 'audience']);

            // The default listing: `where is_active = 1 order by created_at desc`.
            $table->index(['is_active', 'created_at'], 'products_active_recent_idx');

            // Season / fabric-quality chips on the *mixed* listing (no type in
            // the URL), where the ['type', …] indexes cannot help.
            $table->index(['is_active', 'season'], 'products_active_season_idx');
            $table->index(['is_active', 'fabric_quality'], 'products_active_quality_idx');

            // The "Men's / Women's / Unisex" tabs on the mixed listing.
            $table->index(['is_active', 'audience'], 'products_active_audience_idx');

            // A seller's own product list, and the seller order lookups.
            $table->index(['seller_id', 'is_active']);

            // The home page asks for featured rows only, newest first.
            $table->index(['is_featured', 'is_active']);

            // The fabric facet of a type-specific listing.
            $table->index(['type', 'fabric_type_id']);
            $table->index(['type', 'season']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
