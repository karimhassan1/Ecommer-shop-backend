<?php declare(strict_types=1);

namespace App\GraphQL\Queries;

use App\GraphQL\Support\AuthorizesAdmin;
use App\Models\Brand;
use Nodesol\LaraQL\Attributes\Query;

/**
 * Every brand with the number of products carrying it, for the admin screen.
 *
 * Unlike the storefront's brand facet (which hides brands nothing is filed
 * under) this lists the whole table, so an administrator can see a label they
 * created but have not used yet.
 *
 * The listing is paginated server-side: `first` is clamped so a caller cannot
 * ask for the whole table in one page.
 */
#[Query(
    name: 'AdminBrands',
    query: '@field(resolver:"AdminBrands") @guard @permission(require: ["brand.view"])',
    filters: [
        'search: String',
        'page: Int',
        'first: Int! = 20',
    ],
    return_type: 'BrandPaginator!',
)]
class AdminBrands
{
    use AuthorizesAdmin;

    /** Hard ceiling on `first`, so one request can never load the whole table. */
    public const MAX_PER_PAGE = 100;

    /** @param array{} $args */
    public function __invoke($root, array $args)
    {
        $search = trim((string) ($args['search'] ?? ''));

        $user = $this->requireAdmin();

        return Brand::query()
            ->withCount('products')
            // A seller only trades their own catalogue, so the brand screen
            // counts *their* products: a label nobody sells under is not theirs
            // to manage. Staff and administrators see the whole shop.
            ->when(
                $user->isSeller(),
                fn ($query) => $query->whereHas(
                    'products',
                    fn ($product) => $product->where('seller_id', $user->id)
                )
            )
            ->when($search !== '', function ($query) use ($search): void {
                $term = '%'.strtolower($search).'%';

                $query->where(function ($nested) use ($term): void {
                    $nested->whereRaw('lower(name) like ?', [$term])
                        ->orWhereRaw('lower(coalesce(slug, \'\')) like ?', [$term]);
                });
            })
            ->orderBy('name')
            ->paginate(
                perPage: min((int) ($args['first'] ?? 20), self::MAX_PER_PAGE),
                page: isset($args['page']) ? max(1, (int) $args['page']) : null,
            );
    }
}
