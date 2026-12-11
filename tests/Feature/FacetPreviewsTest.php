<?php

namespace Tests\Feature;

use App\Models\FabricType;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Nuwave\Lighthouse\Testing\MakesGraphQLRequests;
use Tests\CreatesCatalog;
use Tests\TestCase;

/**
 * The facet strip's cover photos are answered in one request.
 *
 * The storefront used to resolve a tile at a time — one `BrowseProducts` per
 * fabric, per season — so a clothing page opened with a burst of requests that
 * grew with every fabric the shop added. `FacetPreviews` answers the whole strip
 * at once; these tests pin down the contract the tiles rely on:
 *
 *   · every asked-for key comes back, carrying that facet's newest product photo
 *   · a facet with no active product comes back without a picture (the tile
 *     falls back to its icon) instead of an error
 *   · a perfume never appears in a clothing strip
 */
class FacetPreviewsTest extends TestCase
{
    use CreatesCatalog;
    use MakesGraphQLRequests;
    use RefreshDatabase;

    /** A one-fabric garment, so the strip has something to show. */
    protected function garmentOf(string $fabricName, array $attributes = []): Product
    {
        $fabric = FabricType::firstOrCreate(
            ['slug' => strtolower($fabricName)],
            ['name' => $fabricName, 'is_active' => true]
        );

        return $this->clothingProduct(array_merge([
            'fabric_type_id' => $fabric->id,
            'season' => Product::SEASON_SUMMER,
        ], $attributes));
    }

    public function test_every_requested_facet_comes_back_with_a_photo(): void
    {
        config(['media.url' => 'https://media.example.test']);
        $fabric = FabricType::create(['name' => 'Lawn', 'slug' => 'lawn', 'is_active' => true]);
        $this->garmentOf('Lawn');

        $this->graphQL(/** @lang GraphQL */ '
            query Facets($fabrics: [ID!], $seasons: [String!]) {
                FacetPreviews(type: "clothing", fabric_type_ids: $fabrics, seasons: $seasons) {
                    fabrics { key label image }
                    seasons { key label image }
                }
            }
        ', [
            'fabrics' => [(string) $fabric->id],
            'seasons' => [Product::SEASON_SUMMER],
        ])
            ->assertJsonMissingPath('errors')
            ->assertJsonPath('data.FacetPreviews.fabrics.0.key', "fabric:{$fabric->id}")
            ->assertJsonPath('data.FacetPreviews.fabrics.0.label', 'Lawn')
            ->assertJsonPath('data.FacetPreviews.seasons.0.key', 'season:summer')
            // The photo is the one the catalog fixture attached to the variant.
            ->assertJsonPath('data.FacetPreviews.fabrics.0.image', 'https://media.example.test/products/test.jpg')
            ->assertJsonPath('data.FacetPreviews.seasons.0.image', 'https://media.example.test/products/test.jpg');
    }

    public function test_a_facet_with_nothing_in_it_returns_no_picture(): void
    {
        $fabric = FabricType::create(['name' => 'Velvet', 'slug' => 'velvet', 'is_active' => true]);

        $this->graphQL(/** @lang GraphQL */ '
            query Facets($fabrics: [ID!]) {
                FacetPreviews(type: "clothing", fabric_type_ids: $fabrics) {
                    fabrics { key image }
                }
            }
        ', ['fabrics' => [(string) $fabric->id]])
            ->assertJsonMissingPath('errors')
            // The key still comes back, so the tile can render its icon rather
            // than disappear; only the picture is absent.
            ->assertJsonPath('data.FacetPreviews.fabrics.0.key', "fabric:{$fabric->id}")
            ->assertJsonPath('data.FacetPreviews.fabrics.0.image', null);
    }

    public function test_a_perfume_never_appears_in_a_clothing_strip(): void
    {
        $fabric = FabricType::create(['name' => 'Linen', 'slug' => 'linen', 'is_active' => true]);
        $perfume = $this->perfumeProduct();

        // A perfume carries no fabric, but give it the same id to prove the type
        // filter is what excludes it, not the missing column.
        $perfume->forceFill(['fabric_type_id' => $fabric->id])->save();

        $this->graphQL(/** @lang GraphQL */ '
            query Facets($fabrics: [ID!]) {
                FacetPreviews(type: "clothing", fabric_type_ids: $fabrics) {
                    fabrics { key image }
                }
            }
        ', ['fabrics' => [(string) $fabric->id]])
            ->assertJsonMissingPath('errors')
            ->assertJsonPath('data.FacetPreviews.fabrics.0.image', null);
    }

    public function test_no_filters_means_no_rows(): void
    {
        $this->graphQL(/** @lang GraphQL */ '
            query {
                FacetPreviews { fabrics { key } seasons { key } colors { key } }
            }
        ')
            ->assertJsonMissingPath('errors')
            ->assertJsonCount(0, 'data.FacetPreviews.fabrics')
            ->assertJsonCount(0, 'data.FacetPreviews.seasons')
            ->assertJsonCount(0, 'data.FacetPreviews.colors');
    }
}
