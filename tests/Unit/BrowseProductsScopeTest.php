<?php

namespace Tests\Unit;

use App\GraphQL\Queries\BrowseProducts;
use App\Models\User;
use GraphQL\Error\UserError;
use Mockery;
use Tests\TestCase;

/**
 * The seller scoping rules of `BrowseProducts`.
 *
 * This query backs the public storefront *and* the admin product table, and the
 * two must treat a signed in seller differently:
 *
 *   storefront   the whole active catalogue, exactly like a guest
 *   panel        only their own rows
 *
 * The rules are asserted on the SQL the resolver builds rather than through a
 * GraphQL round trip; no table is touched, so the test needs no database rows —
 * only the connection configuration `toSql()` needs to quote identifiers.
 *
 * `User::isSeller()` / `isStaff()` are role lookups, so they are stubbed on a
 * partial mock: what is under test is which of them the resolver consults and
 * when, not how spatie answers.
 */
class BrowseProductsScopeTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    /** A user whose role predicates are fixed, standing in for a real account. */
    protected function account(int $id, bool $seller, bool $staff): User
    {
        $user = Mockery::mock(User::class)->makePartial();
        $user->forceFill(['id' => $id]);
        $user->shouldReceive('isSeller')->andReturn($seller);
        $user->shouldReceive('isStaff')->andReturn($staff);

        return $user;
    }

    protected function seller(int $id = 7): User
    {
        return $this->account($id, seller: true, staff: true);
    }

    protected function admin(int $id = 1): User
    {
        return $this->account($id, seller: false, staff: true);
    }

    protected function customer(int $id = 9): User
    {
        return $this->account($id, seller: false, staff: false);
    }

    /** @param  array<string, mixed>  $args */
    protected function sql(array $args, ?User $user): string
    {
        return (new BrowseProducts)->buildQuery($args, $user)->toSql();
    }

    public function test_a_public_storefront_read_is_never_scoped_to_a_seller(): void
    {
        $sql = $this->sql(['type' => 'perfume', 'first' => 12], $this->seller());

        // No `seller_id` condition at all: the seller is a shopper on these pages.
        $this->assertStringNotContainsString('seller_id', $sql);
        $this->assertStringContainsString('"is_active"', $sql);
    }

    public function test_a_guest_and_a_seller_get_the_same_storefront_query(): void
    {
        $args = ['type' => 'clothing', 'order_by' => 'newest'];

        $this->assertSame(
            $this->sql($args, $this->seller()),
            $this->sql($args, null),
        );
    }

    public function test_the_admin_table_scopes_a_seller_to_their_own_rows(): void
    {
        $sql = $this->sql(['mine' => true, 'include_inactive' => true], $this->seller());

        // The management listing is the seller's own shelf, drafts included.
        $this->assertStringContainsString('"seller_id" = ?', $sql);
        $this->assertStringNotContainsString('"is_active" = ?', $sql);
    }

    public function test_the_storefront_still_hides_drafts_from_a_seller(): void
    {
        $sql = $this->sql(['type' => 'perfume'], $this->seller());

        $this->assertStringContainsString('"is_active" = ?', $sql);
        $this->assertStringNotContainsString('seller_id', $sql);
    }

    public function test_the_draft_inclusive_listing_scopes_a_seller_even_without_mine(): void
    {
        $sql = $this->sql(['include_inactive' => true], $this->seller());

        $this->assertStringContainsString('"seller_id" = ?', $sql);
    }

    public function test_a_customer_is_never_scoped_by_owner(): void
    {
        // No management flag: a customer sees the whole catalogue.
        $this->assertStringNotContainsString('seller_id', $this->sql([], $this->customer()));

        // `mine` is meaningless for a shopper — they own no listings, so the
        // only possible answer is the empty set, never somebody else's rows.
        $this->assertStringContainsString('"seller_id" = ?', $this->sql(['mine' => true], $this->customer()));
    }

    public function test_an_administrator_sees_every_row_in_the_panel(): void
    {
        // Neither the plain listing nor the draft-inclusive one narrows staff.
        foreach ([[], ['include_inactive' => true]] as $args) {
            $this->assertStringNotContainsString(
                'seller_id',
                $this->sql($args, $this->admin()),
                'An administrator is never narrowed by seller_id.'
            );
        }

        // `mine` still means "the rows I listed myself", which is what the
        // product table's owner filter asks for.
        $this->assertStringContainsString(
            '"seller_id" = ?',
            $this->sql(['mine' => true], $this->admin())
        );
    }

    public function test_a_guest_cannot_list_drafts(): void
    {
        $this->expectException(UserError::class);
        $this->expectExceptionMessage('You must be signed in as staff to list unlisted products.');

        $this->sql(['include_inactive' => true], null);
    }

    public function test_a_customer_cannot_list_drafts(): void
    {
        $this->expectException(UserError::class);

        $this->sql(['include_inactive' => true], $this->customer());
    }

    public function test_a_seller_may_list_their_own_drafts(): void
    {
        // A seller is staff for this check, so the admin table opens for them.
        $this->assertStringContainsString(
            'seller_id',
            $this->sql(['include_inactive' => true], $this->seller())
        );
    }
}
