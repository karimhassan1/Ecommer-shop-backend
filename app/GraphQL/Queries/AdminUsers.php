<?php

declare(strict_types=1);

namespace App\GraphQL\Queries;

use App\GraphQL\Support\AuthorizesAdmin;
use App\Models\User;
use Nodesol\LaraQL\Attributes\Query;

/**
 * The admin "Customers & team" listing, paginated server-side.
 *
 * This resolver exists because the generic LaraQL `users` collection could not
 * answer the two things the screen needs from the database:
 *
 *   · a case-insensitive search across name, email and phone, and
 *   · the "team / customers" split — a team member is anyone holding a role,
 *     a customer is anyone without one.
 *
 * The generic collection stays for API clients; the panel reads this one so a
 * large account table never reaches the browser in one response.
 */
#[Query(
    name: 'AdminUsers',
    query: '@field(resolver:"AdminUsers") @guard @permission(require: ["user.view"])',
    filters: [
        'search: String',
        'scope: String = "all"',
        'page: Int',
        'first: Int! = 20',
    ],
    return_type: 'UserPaginator!',
)]
class AdminUsers
{
    use AuthorizesAdmin;

    /** Hard ceiling on `first`, so one request can never load the whole table. */
    public const MAX_PER_PAGE = 100;

    /** @param array{} $args */
    public function __invoke($root, array $args)
    {
        $search = trim((string) ($args['search'] ?? ''));
        $scope = (string) ($args['scope'] ?? 'all');

        $user = $this->requireAdmin();

        return User::query()
            ->with(['roles:id,name'])
            // "Team" means anyone who holds a role (seller, manager, support,
            // super admin); "customers" is everyone else. The generic `users`
            // collection cannot express this, which is why this resolver exists.
            ->when(
                $scope === 'team',
                fn ($query) => $query->whereHas('roles')
            )
            ->when(
                $scope === 'customers',
                fn ($query) => $query->whereDoesntHave('roles')
            )
            ->when($search !== '', function ($query) use ($search): void {
                $term = '%'.strtolower($search).'%';

                $query->where(function ($nested) use ($term): void {
                    $nested->whereRaw('lower(name) like ?', [$term])
                        ->orWhereRaw('lower(email) like ?', [$term])
                        ->orWhereRaw('lower(coalesce(phone, \'\')) like ?', [$term]);
                });
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(
                perPage: min((int) ($args['first'] ?? 20), self::MAX_PER_PAGE),
                page: isset($args['page']) ? max(1, (int) $args['page']) : null,
            );
    }
}
