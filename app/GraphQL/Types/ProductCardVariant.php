<?php declare(strict_types=1);

namespace App\GraphQL\Types;

use Nodesol\LaraQL\Attributes\Type;

/**
 * One variant of a product, as exposed on `Product.card_variants`.
 *
 * The interactive product card uses this to answer three questions without a
 * second request: which colour/size combination is this, is it buyable, and
 * which photo belongs to it. The product page keeps using the richer
 * `variants` / `colors` / `volumes` fields.
 */
#[Type(
    name: 'ProductCardVariant',
    columns: [
        'id' => 'ID!',
        'color_id' => 'ID',
        'size_id' => 'ID',
        'volume_id' => 'ID',
        'color_name' => 'String',
        'size_label' => 'String',
        'video_url' => 'String',
        'hex' => 'String',
        'in_stock' => 'Boolean!',
        'price' => 'Float!',
        'was_price' => 'Float',
        'discount_percent' => 'Int!',
        'image_urls' => '[String!]!',
    ],
)]
class ProductCardVariant
{
    /**
     * @param  array<int, string>  $image_urls
     */
    public function __construct(
        public int $id = 0,
        public ?int $color_id = null,
        public ?int $size_id = null,
        public ?int $volume_id = null,
        public ?string $color_name = null,
        public ?string $size_label = null,
        public ?string $video_url = null,
        public ?string $hex = null,
        public bool $in_stock = false,
        public float $price = 0.0,
        public ?float $was_price = null,
        public int $discount_percent = 0,
        public array $image_urls = [],
    ) {}
}
