<?php

declare(strict_types=1);

namespace App\GraphQL\Queries;

use App\GraphQL\Support\AuthorizesAdmin;
use App\Models\Color;
use App\Models\Size;
use App\Models\Volume;
use GraphQL\Error\UserError;
use Nodesol\LaraQL\Attributes\Query;
use Nodesol\LaraQL\Attributes\Type;

/**
 * The three master variant lists in one request, each paginated server-side.
 *
 * The admin "Variant lists" screen manages colours, sizes and perfume volumes
 * from one tabbed page. The storefront variant (`VariantMasters`) returns the
 * whole of each list because the product form and the filters need them in
 * full; this resolver is the admin listing, where the tables can grow past
 * what one response should carry, so each tab asks for its own page.
 */
#[Type(
    columns: [
        'colors' => 'ColorPaginator!',
        'sizes' => 'SizePaginator!',
        'volumes' => 'VolumePaginator!',
    ]
)]
#[Query(
    name: 'VariantMasterList',
    query: '@field(resolver:"VariantMasterList") @guard @permission(require: ["product.view"])',
    filters: [
        'search: String',
        'page: Int',
        'first: Int! = 20',
    ],
    return_type: 'VariantMasterList!',
)]
class VariantMasterList
{
    use AuthorizesAdmin;

    /** Hard ceiling on `first`, so one request can never load the whole table. */
    public const MAX_PER_PAGE = 100;

    /** @param array{} $args */
    public function __invoke($root, array $args)
    {
        $this->requireAdmin();

        $search = trim((string) ($args['search'] ?? ''));
        $perPage = min((int) ($args['first'] ?? 20), self::MAX_PER_PAGE);
        $page = isset($args['page']) ? max(1, (int) $args['page']) : null;

        $like = fn () => fn ($query) => $query->where(function ($nested) use ($search): void {
            $term = '%'.strtolower($search).'%';

            $nested->whereRaw('lower(name) like ?', [$term]);
        });

        return [
            'colors' => Color::query()
                ->when($search !== '', $like())
                ->orderBy('sort_order')
                ->orderBy('name')
                ->paginate(perPage: $perPage, page: $page),

            'sizes' => Size::query()
                ->when($search !== '', $like())
                ->orderBy('sort_order')
                ->orderBy('name')
                ->paginate(perPage: $perPage, page: $page),

            'volumes' => Volume::query()
                // The volume list sorts on the numeric weight, not the label.
                ->when($search !== '', fn ($query) => $query->where(function ($nested) use ($search): void {
                    $term = '%'.strtolower($search).'%';

                    $nested->whereRaw('lower(label) like ?', [$term]);
                }))
                ->orderBy('sort_order')
                ->orderBy('ml')
                ->paginate(perPage: $perPage, page: $page),
        ];
    }
}
