<?php

namespace Tests\Feature;

use App\Models\Color;
use App\Models\Size;
use App\Models\Volume;
use Database\Seeders\VariantMasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Nuwave\Lighthouse\Testing\MakesGraphQLRequests;
use Tests\CreatesStaffUsers;
use Tests\TestCase;

/**
 * The admin "Variant lists" listing: three master lists, each paginated
 * server-side behind one request.
 *
 * The tabs share a page size and search term, so the contract is: a page of
 * rows per list, honest paginatorInfo per list, the active tab's data carrying
 * the page that was asked for, and the whole thing refusing anyone without
 * `product.view`.
 */
class VariantMasterListTest extends TestCase
{
    use CreatesStaffUsers;
    use MakesGraphQLRequests;
    use RefreshDatabase;

    protected function seedMasters(): void
    {
        $this->seed(VariantMasterSeeder::class);

        foreach (range(1, 25) as $i) {
            Color::create(['name' => 'Shade '.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'sort_order' => 100 + $i]);
        }
    }

    public function test_the_admin_variant_lists_are_paginated(): void
    {
        $this->seedMasters();

        // The seeder ships its own colours, so the total is read rather than
        // assumed: the assertion is about the page shape, not the fixture size.
        $total = Color::count();
        $expectedLastPage = (int) ceil($total / 10);

        $this->actingAs($this->adminUser())
            ->graphQL(/** @lang GraphQL */ '
                query {
                    VariantMasterList(first: 10, page: 2) {
                        colors {
                            data { name }
                            paginatorInfo { total lastPage currentPage perPage }
                        }
                        sizes { paginatorInfo { total } }
                        volumes { paginatorInfo { total } }
                    }
                }
            ')
            ->assertJsonMissingPath('errors')
            ->assertJsonCount(10, 'data.VariantMasterList.colors.data')
            ->assertJsonPath('data.VariantMasterList.colors.paginatorInfo.total', $total)
            ->assertJsonPath('data.VariantMasterList.colors.paginatorInfo.lastPage', $expectedLastPage)
            ->assertJsonPath('data.VariantMasterList.colors.paginatorInfo.currentPage', 2)
            ->assertJsonPath('data.VariantMasterList.colors.paginatorInfo.perPage', 10);
    }

    public function test_the_search_narrows_every_list(): void
    {
        $this->seedMasters();

        $this->actingAs($this->adminUser())
            ->graphQL(/** @lang GraphQL */ '
                query {
                    VariantMasterList(search: "shade 1", first: 5) {
                        colors {
                            data { name }
                            paginatorInfo { total }
                        }
                    }
                }
            ')
            ->assertJsonMissingPath('errors')
            // "Shade 10" through "Shade 19" — the substring "shade 1" is not
            // inside "shade 01".
            ->assertJsonPath('data.VariantMasterList.colors.paginatorInfo.total', 10)
            ->assertJsonCount(5, 'data.VariantMasterList.colors.data');
    }

    public function test_guests_and_customers_cannot_read_the_admin_lists(): void
    {
        $this->seedMasters();

        $this->graphQL(/** @lang GraphQL */ '
            query { VariantMasterList { colors { data { id } } } }
        ')->assertJsonPath('errors.0.message', function (string $message): bool {
            return str_contains($message, 'Unauthenticated')
                || str_contains($message, 'not allowed');
        });

        $this->actingAs(\App\Models\User::factory()->create())
            ->graphQL(/** @lang GraphQL */ '
                query { VariantMasterList { colors { data { id } } } }
            ')
            ->assertJsonPath('errors.0.message', 'You are not allowed to perform this action.');
    }
}
