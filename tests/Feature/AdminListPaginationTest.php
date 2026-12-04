<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\FabricType;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Nuwave\Lighthouse\Testing\MakesGraphQLRequests;
use Tests\CreatesStaffUsers;
use Tests\TestCase;

/**
 * Server-side pagination of the admin listings.
 *
 * Each screen asks the API for one page at a time, so these tests pin down the
 * paginator contract the panel is built on:
 *
 *   · paginatorInfo (total / lastPage / currentPage) matches the data sent
 *   · page 2 carries the *next* rows, not the first ones again
 *   · a search narrows the result set before the page is cut
 *   · `first` is clamped, so no caller can pull the whole table in one request
 *   · the roles-based team / customer split stays correct under pagination
 */
class AdminListPaginationTest extends TestCase
{
    use CreatesStaffUsers;
    use MakesGraphQLRequests;
    use RefreshDatabase;

    public function test_admin_brands_are_paginated(): void
    {
        // Names are padded so the alphabetical order is deterministic.
        foreach (range(1, 25) as $i) {
            Brand::create(['name' => 'Brand '.str_pad((string) $i, 2, '0', STR_PAD_LEFT)]);
        }

        $this->actingAs($this->adminUser())
            ->graphQL(/** @lang GraphQL */ '
                query {
                    AdminBrands(first: 10, page: 1) {
                        data { name }
                        paginatorInfo { count currentPage lastPage total perPage }
                    }
                }
            ')
            ->assertJsonMissingPath('errors')
            ->assertJsonCount(10, 'data.AdminBrands.data')
            ->assertJsonPath('data.AdminBrands.data.0.name', 'Brand 01')
            ->assertJsonPath('data.AdminBrands.paginatorInfo.count', 10)
            ->assertJsonPath('data.AdminBrands.paginatorInfo.currentPage', 1)
            ->assertJsonPath('data.AdminBrands.paginatorInfo.lastPage', 3)
            ->assertJsonPath('data.AdminBrands.paginatorInfo.total', 25)
            ->assertJsonPath('data.AdminBrands.paginatorInfo.perPage', 10);

        // Page 2 carries the next slice, not the first rows again.
        $this->actingAs($this->adminUser())
            ->graphQL(/** @lang GraphQL */ '
                query {
                    AdminBrands(first: 10, page: 2) { data { name } }
                }
            ')
            ->assertJsonMissingPath('errors')
            ->assertJsonCount(10, 'data.AdminBrands.data')
            ->assertJsonPath('data.AdminBrands.data.0.name', 'Brand 11');
    }

    public function test_admin_brands_first_is_clamped(): void
    {
        foreach (range(1, 12) as $i) {
            Brand::create(['name' => 'Brand '.str_pad((string) $i, 2, '0', STR_PAD_LEFT)]);
        }

        $this->actingAs($this->adminUser())
            ->graphQL(/** @lang GraphQL */ '
                query {
                    AdminBrands(first: 5000) {
                        data { name }
                        paginatorInfo { count perPage lastPage }
                    }
                }
            ')
            ->assertJsonMissingPath('errors')
            ->assertJsonPath('data.AdminBrands.paginatorInfo.perPage', 100)
            ->assertJsonPath('data.AdminBrands.paginatorInfo.count', 12)
            ->assertJsonPath('data.AdminBrands.paginatorInfo.lastPage', 1);
    }

    public function test_admin_brands_search_combines_with_pagination(): void
    {
        foreach (range(1, 15) as $i) {
            Brand::create(['name' => 'Winter '.str_pad((string) $i, 2, '0', STR_PAD_LEFT)]);
        }
        Brand::create(['name' => 'Summer Breeze']);

        // The search narrows the set before the page is cut, so the only
        // matching row is the one returned.
        $this->actingAs($this->adminUser())
            ->graphQL(/** @lang GraphQL */ '
                query {
                    AdminBrands(search: "summer", first: 10, page: 1) {
                        data { name }
                        paginatorInfo { total }
                    }
                }
            ')
            ->assertJsonMissingPath('errors')
            ->assertJsonCount(1, 'data.AdminBrands.data')
            ->assertJsonPath('data.AdminBrands.data.0.name', 'Summer Breeze')
            ->assertJsonPath('data.AdminBrands.paginatorInfo.total', 1);
    }

    public function test_admin_categories_are_paginated_by_type(): void
    {
        foreach (range(1, 12) as $i) {
            Category::create(['name' => 'Clothing Cut '.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'type' => 'clothing']);
        }
        foreach (range(1, 8) as $i) {
            Category::create(['name' => 'Perfume Note '.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'type' => 'perfume']);
        }

        $this->actingAs($this->adminUser())
            ->graphQL(/** @lang GraphQL */ '
                query {
                    all: AdminCategories(first: 5, page: 1) {
                        data { name }
                        paginatorInfo { total lastPage }
                    }
                    clothing: AdminCategories(type: "clothing", first: 5, page: 1) {
                        data { type }
                        paginatorInfo { total }
                    }
                }
            ')
            ->assertJsonMissingPath('errors')
            ->assertJsonCount(5, 'data.all.data')
            ->assertJsonPath('data.all.paginatorInfo.total', 20)
            ->assertJsonPath('data.all.paginatorInfo.lastPage', 4)
            ->assertJsonCount(5, 'data.clothing.data')
            ->assertJsonPath('data.clothing.paginatorInfo.total', 12);

        // Page 3 continues the (type, sort, name) order: the tail of the
        // clothing block, then the start of the perfume one.
        $this->actingAs($this->adminUser())
            ->graphQL(/** @lang GraphQL */ '
                query {
                    AdminCategories(first: 5, page: 3) { data { name } }
                }
            ')
            ->assertJsonMissingPath('errors')
            ->assertJsonPath('data.AdminCategories.data.0.name', 'Clothing Cut 11')
            ->assertJsonPath('data.AdminCategories.data.2.name', 'Perfume Note 01');
    }

    public function test_admin_fabric_types_are_paginated(): void
    {
        foreach (range(1, 7) as $i) {
            FabricType::create(['name' => 'Fabric '.str_pad((string) $i, 2, '0', STR_PAD_LEFT)]);
        }
        // A retired fabric is hidden from the listing *before* the page is cut.
        FabricType::create(['name' => 'Retired Fabric', 'is_active' => false]);

        $this->actingAs($this->adminUser())
            ->graphQL(/** @lang GraphQL */ '
                query {
                    AdminFabricTypes(first: 3, page: 2) {
                        data { name }
                        paginatorInfo { total lastPage currentPage }
                    }
                }
            ')
            ->assertJsonMissingPath('errors')
            ->assertJsonCount(3, 'data.AdminFabricTypes.data')
            ->assertJsonPath('data.AdminFabricTypes.data.0.name', 'Fabric 04')
            ->assertJsonPath('data.AdminFabricTypes.paginatorInfo.total', 7)
            ->assertJsonPath('data.AdminFabricTypes.paginatorInfo.lastPage', 3)
            ->assertJsonPath('data.AdminFabricTypes.paginatorInfo.currentPage', 2);
    }

    public function test_admin_users_are_paginated_searched_and_scoped(): void
    {
        // The admin viewing the screen, plus 8 customers and 4 staff members.
        $admin = $this->adminUser();
        foreach (range(1, 8) as $i) {
            User::factory()->create([
                'name' => 'Customer '.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
            ]);
        }
        foreach (['manager', 'support', 'catalog-manager', RoleSeeder::SELLER] as $i => $role) {
            $this->staffUser($role, ['name' => 'Team Member '.($i + 1)]);
        }

        $this->actingAs($admin)
            ->graphQL(/** @lang GraphQL */ '
                query {
                    everyone: AdminUsers(first: 5, page: 1) {
                        data { name }
                        paginatorInfo { total lastPage }
                    }
                    team: AdminUsers(scope: "team", first: 100) {
                        data { name }
                        paginatorInfo { total }
                    }
                    customers: AdminUsers(scope: "customers", first: 100) {
                        data { name }
                        paginatorInfo { total }
                    }
                }
            ')
            ->assertJsonMissingPath('errors')
            ->assertJsonCount(5, 'data.everyone.data')
            // The viewing admin holds a role too, hence 5 on "team".
            ->assertJsonPath('data.team.paginatorInfo.total', 5)
            ->assertJsonPath('data.customers.paginatorInfo.total', 8)
            ->assertJsonPath('data.everyone.paginatorInfo.total', 13)
            ->assertJsonPath('data.everyone.paginatorInfo.lastPage', 3);

        // The search reaches the name before the page is cut.
        $this->actingAs($admin)
            ->graphQL(/** @lang GraphQL */ '
                query {
                    AdminUsers(search: "customer 07") {
                        data { name }
                        paginatorInfo { total }
                    }
                }
            ')
            ->assertJsonMissingPath('errors')
            ->assertJsonCount(1, 'data.AdminUsers.data')
            ->assertJsonPath('data.AdminUsers.data.0.name', 'Customer 07')
            ->assertJsonPath('data.AdminUsers.paginatorInfo.total', 1);
    }

    public function test_guests_and_customers_cannot_reach_the_paginated_lists(): void
    {
        Brand::create(['name' => 'Rosera Bloom']);

        $this->graphQL(/** @lang GraphQL */ '
            query {
                brands: AdminBrands { data { id } }
                users: AdminUsers { data { id } }
            }
        ')->assertJsonPath('errors.0.message', function (string $message): bool {
            return str_contains($message, 'Unauthenticated')
                || str_contains($message, 'not allowed');
        });

        $this->actingAs(User::factory()->create())
            ->graphQL(/** @lang GraphQL */ '
                query {
                    brands: AdminBrands { data { id } }
                    users: AdminUsers { data { id } }
                }
            ')
            ->assertJsonPath('errors.0.message', 'You are not allowed to perform this action.');
    }
}