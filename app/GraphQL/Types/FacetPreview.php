<?php declare(strict_types=1);

namespace App\GraphQL\Types;

use Nodesol\LaraQL\Attributes\Type;

/**
 * One tile's cover photo in the "Shop by fabric / season / colour" strip.
 *
 * `key` is the identifier the storefront already uses for a tile
 * (`fabric:2`, `season:summer`, `color:5`), so the whole strip can be answered
 * in one request and joined to the tiles by key.
 */
#[Type(
    name: 'FacetPreview',
    columns: [
        'key' => 'String!',
        'label' => 'String!',
        'image' => 'String',
    ],
)]
class FacetPreview
{
    public function __construct(
        public string $key,
        public string $label = '',
        public ?string $image = null,
    ) {}
}
