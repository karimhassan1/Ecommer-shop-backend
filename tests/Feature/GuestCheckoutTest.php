<?php

namespace Tests\Feature;

use App\Mail\OrderConfirmationMail;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Nuwave\Lighthouse\Testing\MakesGraphQLRequests;
use Tests\CreatesCatalog;
use Tests\TestCase;

/**
 * Guest checkout: an order can be placed without an account.
 *
 * The bag lives in the guest's browser and travels with the mutation, so the
 * API re-validates every line (product, variant, stock) and the order is
 * addressed by the delivery details typed on the checkout page.
 */
class GuestCheckoutTest extends TestCase
{
    use CreatesCatalog;
    use MakesGraphQLRequests;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    protected function address(): array
    {
        return [
            'name' => 'Guest Shopper',
            'phone' => '03001234567',
            'email' => 'guest@example.com',
            'province' => 'Punjab',
            'city' => 'Lahore',
            'street' => '12 Rose Avenue',
        ];
    }

    public function test_a_guest_can_place_an_order_without_an_account(): void
    {
        $product = $this->clothingProduct();
        $variant = $this->defaultVariant($product);

        $this->graphQL(/** @lang GraphQL */ '
            mutation ($address: CheckoutAddressInput!, $items: [GuestCartLineInput!]) {
                PlaceOrder(address: $address, items: $items) {
                    id
                    status
                    subtotal
                    name
                    email
                    items {
                        quantity
                        price
                        line_total
                    }
                }
            }
        ', [
            'address' => $this->address(),
            'items' => [
                ['product_id' => $product->id, 'product_variant_id' => $variant->id, 'quantity' => 2],
            ],
        ])
            ->assertJsonMissingPath('errors')
            ->assertJsonPath('data.PlaceOrder.status', Order::STATUS_PENDING)
            ->assertJsonPath('data.PlaceOrder.subtotal', 13000)
            ->assertJsonPath('data.PlaceOrder.name', 'Guest Shopper')
            ->assertJsonPath('data.PlaceOrder.email', 'guest@example.com')
            ->assertJsonPath('data.PlaceOrder.items.0.line_total', 13000);

        // The order belongs to no account.
        $order = Order::query()->firstOrFail();
        $this->assertNull($order->user_id);
        $this->assertSame(8, $variant->fresh()->stock);

        // The receipt goes to the address typed at checkout.
        Mail::assertSent(OrderConfirmationMail::class, fn (OrderConfirmationMail $mail): bool => $mail->hasTo('guest@example.com'));
    }

    public function test_a_guest_order_without_items_is_refused(): void
    {
        $this->graphQL(/** @lang GraphQL */ '
            mutation ($address: CheckoutAddressInput!) { PlaceOrder(address: $address) { id } }
        ', ['address' => $this->address()])
            ->assertGraphQLErrorMessage('Your cart is empty.');

        $this->assertDatabaseCount('orders', 0);
        Mail::assertNothingSent();
    }

    public function test_a_guest_order_never_oversells_the_stock(): void
    {
        $product = $this->clothingProduct();
        $variant = $this->defaultVariant($product);
        $variant->update(['stock' => 1]);

        $this->graphQL(/** @lang GraphQL */ '
            mutation ($address: CheckoutAddressInput!, $items: [GuestCartLineInput!]) {
                PlaceOrder(address: $address, items: $items) { id }
            }
        ', [
            'address' => $this->address(),
            'items' => [
                ['product_id' => $product->id, 'product_variant_id' => $variant->id, 'quantity' => 2],
            ],
        ])
            ->assertGraphQLErrorMessage('Only 1 item(s) of Silk Bloom Midi Dress (Rose Pink / M) are in stock.');

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(1, $variant->fresh()->stock);
        Mail::assertNothingSent();
    }

    public function test_a_guest_order_merges_duplicate_lines_before_the_stock_check(): void
    {
        $product = $this->clothingProduct();
        $variant = $this->defaultVariant($product);
        $variant->update(['stock' => 2]);

        // Two lines of the same variant: 1 + 1 is a request for two, which
        // the stock can satisfy — and which decrements exactly two.
        $this->graphQL(/** @lang GraphQL */ '
            mutation ($address: CheckoutAddressInput!, $items: [GuestCartLineInput!]) {
                PlaceOrder(address: $address, items: $items) { id }
            }
        ', [
            'address' => $this->address(),
            'items' => [
                ['product_id' => $product->id, 'product_variant_id' => $variant->id, 'quantity' => 1],
                ['product_id' => $product->id, 'product_variant_id' => $variant->id, 'quantity' => 1],
            ],
        ])
            ->assertJsonMissingPath('errors');

        $this->assertSame(2, Order::query()->firstOrFail()->items()->sum('quantity'));
        $this->assertSame(0, $variant->fresh()->stock);
    }

    public function test_a_signed_in_customer_still_checks_out_with_their_own_cart(): void
    {
        $product = $this->clothingProduct();
        $variant = $this->defaultVariant($product);
        $user = User::factory()->create();

        $this->actingAs($user)->graphQL(/** @lang GraphQL */ '
            mutation ($product: ID!, $variant: ID, $quantity: Int!) {
                AddToCart(product_id: $product, product_variant_id: $variant, quantity: $quantity) {
                    items_count
                }
            }
        ', [
            'product' => (string) $product->id,
            'variant' => (string) $variant->id,
            'quantity' => 1,
        ])->assertJsonMissingPath('errors');

        $this->actingAs($user)
            ->graphQL(/** @lang GraphQL */ '
                mutation ($address: CheckoutAddressInput!) { PlaceOrder(address: $address) { id user_id } }
            ', ['address' => $this->address()])
            ->assertJsonMissingPath('errors');

        $this->assertSame($user->id, Order::query()->firstOrFail()->user_id);
    }
}
