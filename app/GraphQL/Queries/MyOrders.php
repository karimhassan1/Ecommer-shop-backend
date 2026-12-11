<?php declare(strict_types=1);

namespace App\GraphQL\Queries;

use App\Models\Order;
use Nodesol\LaraQL\Attributes\Query;

/**
 * The signed in user's own order history.
 *
 * Sales and staff views belong to ManageOrders, not the personal account page.
 */
#[Query(
    name: 'MyOrders',
    query: '@field(resolver:"MyOrders") @guard',
    filters: [
        'page: Int',
        'first: Int! = 20',
    ],
    return_type: 'OrderPaginator!',
)]
class MyOrders
{
    /** @param array{} $args */
    public function __invoke($root, array $args)
    {
        $user = auth()->user();

        $query = Order::query()
            ->with(['items', 'user'])
            ->where('user_id', $user->id)
            ->latest();

        return $query->paginate(
            perPage: max(1, min(100, (int) ($args['first'] ?? 20))),
            page: isset($args['page']) ? (int) $args['page'] : null,
        );
    }
}

