<?php

declare(strict_types=1);

namespace App\GraphQL\Queries;

use App\Models\FabricType;
use App\Models\Product;
use App\Models\ProductVariant;
use Nodesol\LaraQL\Attributes\Query;
use Nodesol\LaraQL\Attributes\Type;

/**
 * The cover photo of every facet tile, in one round trip.
 *
 * The "Shop by fabric / season" strip shows, for each value, the first product
 * that carries it. The storefront used to resolve that one tile at a time — a
 * clothing page with 6 fabrics, 8 colours and 3 seasons opened with 17 separate
 * `BrowseProducts` requests, which was by far the most expensive thing on the
 * page and got worse with every fabric the shop added.
 *
 * This resolver answers the same question for the whole strip at once: it looks
 * each facet up once, then takes the newest active product carrying it.
 *
 * The shape is declared with `#[Type]` on the resolver itself (exactly how
 * `ShopFilters` publishes its facets), and the row type is the `FacetPreview`
 * class, so no hand-written schema is involved.
 */
#[Type(
    columns: [
        'fabrics' => '[FacetPreview!]!',
        'seasons' => '[FacetPreview!]!',
        'colors' => '[FacetPreview!]!',
    ]
)]
#[Query(
    name: 'FacetPreviews',
    query: '@field(resolver:"FacetPreviews")',
    filters: [
        'type: String',
        'fabric_type_ids: [ID!]',
        'seasons: [String!]',
        'color_ids: [ID!]',
    ],
)]
class FacetPreviews
{
    /** How many values one call will resolve, so a huge list cannot fan out. */
    private const MAX_VALUES = 40;

    /** @param array<string, mixed> $args */
    public function __invoke($root, array $args): array
    {
        $type = isset($args['type']) && $args['type'] !== '' ? (string) $args['type'] : null;

        return [
            'fabrics' => $this->fabrics($type, $this->ids($args['fabric_type_ids'] ?? [])),
            'seasons' => $this->seasons($type, $this->strings($args['seasons'] ?? [])),
            'colors' => $this->colors($type, $this->ids($args['color_ids'] ?? [])),
        ];
    }

    /**
     * @param  array<int, int|string>  $ids
     * @return array<int, array<string, mixed>>
     */
    protected function fabrics(?string $type, array $ids): array
    {
        if (! $ids) {
            return [];
        }

        // `fabric_type_id` is a column on products, so this is one indexed
        // lookup per value rather than a join over the whole catalogue.
        $names = FabricType::query()->whereKey($ids)->pluck('name', 'id');

        return array_map(fn (int $id): array => [
            'key' => "fabric:{$id}",
            'label' => (string) ($names[$id] ?? ''),
            'image' => $this->firstImage($type, fn ($query) => $query->where('fabric_type_id', $id)),
        ], $ids);
    }

    /**
     * @param  array<int, string>  $seasons
     * @return array<int, array<string, mixed>>
     */
    protected function seasons(?string $type, array $seasons): array
    {
        return array_map(fn (string $season): array => [
            'key' => "season:{$season}",
            'label' => $season,
            'image' => $this->firstImage($type, fn ($query) => $query->where('season', $season)),
        ], $seasons);
    }

    /**
     * @param  array<int, int|string>  $ids
     * @return array<int, array<string, mixed>>
     */
    protected function colors(?string $type, array $ids): array
    {
        return array_map(fn (int $id): array => [
            'key' => "color:{$id}",
            'label' => '',
            // The storefront draws a colour as a swatch, so this is only a
            // fallback for a client that has no hex.
            'image' => $this->firstImage(
                $type,
                fn ($query) => $query->whereHas(
                    'variants',
                    fn ($variant) => $variant->where('color_id', $id)->where('is_active', true)
                )
            ),
        ], $ids);
    }

    /**
     * The cover photo of the newest active product matching `$scope`.
     *
     * One query per facet value, each stopping at a single row: the database
     * answers "is there one, and what is its picture" without hydrating models.
     */
    protected function firstImage(?string $type, callable $scope): ?string
    {
        $product = Product::query()
            ->where('is_active', true)
            ->when($type !== null, fn ($query) => $query->where('type', $type))
            ->tap($scope)
            ->latest()
            // Only the variants' *images* are needed: `primary_image` is derived
            // from them, so loading the relation eagerly is what keeps this at a
            // couple of queries instead of one per variant.
            ->with(['variants' => fn ($query) => $query->where('is_active', true), 'variants.images'])
            ->first();

        if ($product === null) {
            return null;
        }

        // Reuse the model's own derivation so a card and a facet cover can never
        // disagree about which photo belongs to a product.
        return $product->primary_image
            ?: $product->variants
                ->map(fn (ProductVariant $variant): ?string => $variant->primary_image)
                ->filter()
                ->first();
    }

    /**
     * @param  mixed  $value
     * @return array<int, int>
     */
    protected function ids($value): array
    {
        return array_slice(
            array_values(array_filter(array_map(
                static fn ($id): int => (int) $id,
                is_array($value) ? $value : []
            ))),
            0,
            self::MAX_VALUES
        );
    }

    /**
     * @param  mixed  $value
     * @return array<int, string>
     */
    protected function strings($value): array
    {
        return array_slice(
            array_values(array_filter(array_map(
                static fn ($item): string => trim((string) $item),
                is_array($value) ? $value : []
            ))),
            0,
            self::MAX_VALUES
        );
    }
}
