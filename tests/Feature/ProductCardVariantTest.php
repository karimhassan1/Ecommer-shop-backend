<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Nuwave\Lighthouse\Testing\MakesGraphQLRequests;
use Tests\CreatesCatalog;
use Tests\TestCase;

/**
 * `Product.card_variants`: the flat variant list the interactive card renders.
 *
 * The card swaps its picture when a shopper picks a colour or a size, so each
 * row has to carry that variant's own gallery, its price and whether it is
 * buyable. These tests pin down that shape.
 */
class ProductCardVariantTest extends TestCase
{
    use CreatesCatalog;
    use MakesGraphQLRequests;
    use RefreshDatabase;

    public function test_a_clothing_product_lists_one_row_per_variant_with_its_own_photos(): void
    {
        $product = $this->clothingProduct();

        $pink = $this->color('Rose Pink');
        $ivory = $this->color('Ivory');

        // A second colour with its own single photo.
        $ivoryVariant = $this->addVariant($product, [
            'color_id' => $ivory->id,
            'size_id' => $this->sizeModel('L')->id,
            'price' => 7000,
            'stock' => 3,
            'is_default' => false,
        ]);

        // Replace the placeholder photo with one unique to this variant, which is
        // what lets a swatch swap the card's picture.
        $ivoryVariant->images()->delete();
        $this->addImage($ivoryVariant, 'products/ivory.jpg');

        $this->graphQL(/** @lang GraphQL */ '
            query ($id: ID) {
                product(id: $id) {
                    card_variants {
                        id color_id size_id color_name size_label in_stock price
                        was_price discount_percent image_urls
                    }
                }
            }
        ', ['id' => (string) $product->id])
            ->assertJsonMissingPath('errors')
            ->assertJsonCount(2, 'data.product.card_variants')
            // Every row names the colour it belongs to, so a swatch can find it.
            ->assertJsonPath('data.product.card_variants.0.color_id', (string) $pink->id)
            ->assertJsonPath('data.product.card_variants.0.color_name', 'Rose Pink')
            ->assertJsonPath('data.product.card_variants.0.size_label', 'M')
            // `image_urls` are resolved to absolute URLs by the API, so a card can
            // drop them straight into an <img> regardless of the storage disk.
            ->assertJsonPath(
                'data.product.card_variants.0.image_urls.0',
                fn (string $url): bool => str_ends_with($url, 'products/test.jpg'),
            )
            ->assertJsonPath('data.product.card_variants.1.color_name', 'Ivory')
            ->assertJsonPath('data.product.card_variants.1.size_label', 'L')
            ->assertJsonPath(
                'data.product.card_variants.1.image_urls.0',
                fn (string $url): bool => str_ends_with($url, 'products/ivory.jpg'),
            );
    }

    public function test_a_card_row_reports_the_discounted_price_it_would_charge(): void
    {
        $product = $this->clothingProduct();

        $variant = $this->defaultVariant($product);
        $variant->update(['price' => 5000, 'discount_price' => 4000]);

        $this->graphQL(/** @lang GraphQL */ '
            query ($id: ID) {
                product(id: $id) {
                    card_variants { price was_price discount_percent }
                }
            }
        ', ['id' => (string) $product->id])
            ->assertJsonMissingPath('errors')
            ->assertJsonPath('data.product.card_variants.0.price', 4000)
            ->assertJsonPath('data.product.card_variants.0.was_price', 5000)
            ->assertJsonPath('data.product.card_variants.0.discount_percent', 20);
    }

    public function test_a_perfume_card_row_carries_its_volume(): void
    {
        $product = $this->perfumeProduct();

        $this->graphQL(/** @lang GraphQL */ '
            query ($id: ID) {
                product(id: $id) {
                    card_variants { color_id size_id volume_id size_label in_stock }
                }
            }
        ', ['id' => (string) $product->id])
            ->assertJsonMissingPath('errors')
            ->assertJsonPath('data.product.card_variants.0.color_id', null)
            ->assertJsonPath('data.product.card_variants.0.size_label', '30 ml')
            ->assertJsonPath('data.product.card_variants.0.in_stock', true);
    }

    public function test_a_card_row_carries_the_variant_video(): void
    {
        $product = $this->clothingProduct();

        $this->defaultVariant($product)->update(['video_url' => 'products/clip.mp4']);

        // The card leads its gallery with the selected variant's video, so the
        // row has to resolve the stored path to an absolute URL just like the
        // photos do.
        $this->graphQL(/** @lang GraphQL */ '
            query ($id: ID) {
                product(id: $id) {
                    card_variants { video_url }
                }
            }
        ', ['id' => (string) $product->id])
            ->assertJsonMissingPath('errors')
            ->assertJsonPath(
                'data.product.card_variants.0.video_url',
                fn (string $url): bool => str_ends_with($url, 'products/clip.mp4'),
            );
    }

    public function test_a_sold_out_combination_is_flagged_and_sorted_last(): void
    {
        $product = $this->clothingProduct();

        $ivory = $this->color('Ivory');

        $this->addVariant($product, [
            'color_id' => $ivory->id,
            'size_id' => $this->sizeModel('L')->id,
            'price' => 7000,
            // Nothing on the shelf: the card must not open on this one.
            'stock' => 0,
            'is_default' => false,
        ]);

        $this->graphQL(/** @lang GraphQL */ '{
            product(id: '.(string) $product->id.') {
                card_variants { color_name in_stock }
            }
        }')
            ->assertJsonMissingPath('errors')
            // Buyable rows come first, so the card opens on something it can sell.
            ->assertJsonPath('data.product.card_variants.0.in_stock', true)
            ->assertJsonPath('data.product.card_variants.1.in_stock', false)
            ->assertJsonPath('data.product.card_variants.1.color_name', 'Ivory');
    }
}
