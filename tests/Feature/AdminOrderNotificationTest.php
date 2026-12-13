<?php

namespace Tests\Feature;

use App\Mail\AdminOrderPlacedMail;
use App\Mail\OrderConfirmationMail;
use App\Mail\SellerOrderPlacedMail;
use App\Models\Order;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Nuwave\Lighthouse\Testing\MakesGraphQLRequests;
use Tests\CreatesCatalog;
use Tests\CreatesStaffUsers;
use Tests\TestCase;

/**
 * The shop owner's copy of a placed order.
 *
 * Every order is reported to `ADMIN_EMAIL` with the whole basket, including
 * the shop owned lines that have no seller to notify. When the owner's
 * address is also a seller's — one inbox wearing two hats — that address
 * receives a single mail: the owner's summary, which already contains the
 * seller's lines, so the seller copy is skipped.
 */
class AdminOrderNotificationTest extends TestCase
{
    use CreatesCatalog;
    use CreatesStaffUsers;
    use MakesGraphQLRequests;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    protected function seller(array $attributes = []): User
    {
        return $this->staffUser(RoleSeeder::SELLER, $attributes);
    }

    protected function address(): array
    {
        return [
            'name' => 'Isabella Roman',
            'phone' => '03001234567',
            'email' => 'isabella@example.com',
            'province' => 'Punjab',
            'city' => 'Lahore',
            'street' => '12 Rose Avenue',
            'postal_code' => '54000',
        ];
    }

    protected function fillCart(User $user, int $productId, int $variantId, int $quantity = 1): void
    {
        $this->actingAs($user)->graphQL(/** @lang GraphQL */ '
            mutation ($product: ID!, $variant: ID, $quantity: Int!) {
                AddToCart(product_id: $product, product_variant_id: $variant, quantity: $quantity) {
                    items_count
                }
            }
        ', [
            'product' => (string) $productId,
            'variant' => (string) $variantId,
            'quantity' => $quantity,
        ])->assertJsonMissingPath('errors');
    }

    protected function placeOrder(User $buyer): void
    {
        $this->actingAs($buyer)
            ->graphQL(/** @lang GraphQL */ '
                mutation ($address: CheckoutAddressInput!) { PlaceOrder(address: $address) { id } }
            ', ['address' => $this->address()])
            ->assertJsonMissingPath('errors');
    }

    public function test_the_owner_and_the_seller_each_receive_their_own_mail(): void
    {
        config(['app.admin_email' => 'owner@example.com']);

        $buyer = User::factory()->create();
        $seller = $this->seller(['email' => 'seller@example.com']);
        $variant = $this->defaultVariant($this->clothingProduct(['seller_id' => $seller->id]));

        $this->fillCart($buyer, $variant->product_id, $variant->id, 1);
        $this->placeOrder($buyer);

        Mail::assertSent(OrderConfirmationMail::class, fn (OrderConfirmationMail $mail) => $mail->hasTo('isabella@example.com'));
        Mail::assertSent(AdminOrderPlacedMail::class, fn (AdminOrderPlacedMail $mail) => $mail->hasTo('owner@example.com'));
        Mail::assertSent(SellerOrderPlacedMail::class, fn (SellerOrderPlacedMail $mail) => $mail->hasTo('seller@example.com'));
    }

    public function test_an_order_of_shop_owned_products_still_reaches_the_owner(): void
    {
        config(['app.admin_email' => 'owner@example.com']);

        $buyer = User::factory()->create();
        $variant = $this->defaultVariant($this->perfumeProduct());

        $this->fillCart($buyer, $variant->product_id, $variant->id, 1);
        $this->placeOrder($buyer);

        // No seller owns the line, so the owner's summary is the only
        // internal mail the order produces.
        Mail::assertSent(AdminOrderPlacedMail::class, 1);
        Mail::assertNotSent(SellerOrderPlacedMail::class);
    }

    public function test_when_the_owner_is_also_the_seller_the_shared_inbox_receives_one_mail(): void
    {
        config(['app.admin_email' => 'owner@example.com']);

        $buyer = User::factory()->create();
        $owner = $this->seller(['email' => 'Owner@Example.com']);
        $variant = $this->defaultVariant($this->clothingProduct(['seller_id' => $owner->id]));

        $this->fillCart($buyer, $variant->product_id, $variant->id, 2);
        $this->placeOrder($buyer);

        // One inbox, two hats: the owner's summary stands in for the seller's
        // copy (the match ignores case), so the shared address is mailed once.
        Mail::assertSent(AdminOrderPlacedMail::class, fn (AdminOrderPlacedMail $mail) => $mail->hasTo('owner@example.com'));
        Mail::assertNotSent(SellerOrderPlacedMail::class);

        // The customer's receipt is unaffected.
        Mail::assertSent(OrderConfirmationMail::class, fn (OrderConfirmationMail $mail) => $mail->hasTo('isabella@example.com'));
    }

    public function test_without_a_configured_owner_address_the_sellers_still_hear_about_the_order(): void
    {
        config(['app.admin_email' => '']);

        $buyer = User::factory()->create();
        $seller = $this->seller();
        $variant = $this->defaultVariant($this->clothingProduct(['seller_id' => $seller->id]));

        $this->fillCart($buyer, $variant->product_id, $variant->id, 1);
        $this->placeOrder($buyer);

        Mail::assertNotSent(AdminOrderPlacedMail::class);
        Mail::assertSent(SellerOrderPlacedMail::class, fn (SellerOrderPlacedMail $mail) => $mail->hasTo($seller->email));
    }

    /**
     * The mail the owner actually receives.
     *
     * Rendered the way Laravel will send it, so this checks the real markup:
     * every line with who sells it (shop owned lines included), the charges
     * and the button into the admin order table.
     */
    public function test_the_owner_mail_shows_every_line_its_seller_and_the_admin_link(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create(['name' => 'Ayesha Khan']);
        $sold = $this->perfumeProduct(['name' => 'Rose Oud', 'seller_id' => $seller->id]);
        $shopOwned = $this->clothingProduct(['name' => 'Silk Bloom']);

        $order = Order::create([
            'user_id' => $buyer->id,
            'name' => 'Buyer Name',
            'phone' => '03001234567',
            'email' => 'buyer@example.com',
            'province' => 'Punjab',
            'city' => 'Lahore',
            'street' => '1 Rose Ave',
            'subtotal' => 9500,
            'shipping_amount' => 9.90,
            'cod_fee' => 0,
            'total_amount' => 9509.90,
            'status' => Order::STATUS_PENDING,
            'payment_method' => Order::PAYMENT_COD,
        ]);

        $order->items()->create([
            'product_id' => $sold->id,
            'product_variant_id' => $this->defaultVariant($sold)->id,
            'product_name' => $sold->name,
            'product_type' => $sold->type,
            'quantity' => 1,
            'price' => 8500,
        ]);

        $order->items()->create([
            'product_id' => $shopOwned->id,
            'product_variant_id' => $this->defaultVariant($shopOwned)->id,
            'product_name' => $shopOwned->name,
            'product_type' => $shopOwned->type,
            'quantity' => 1,
            'price' => 1000,
        ]);

        $order = $order->fresh(['items.product.seller', 'user']);

        $html = (string) (new AdminOrderPlacedMail($order))->render();

        // The seller of the sold line and the shop label for the other one.
        $this->assertStringContainsString('Ayesha Khan', $html);
        $this->assertStringContainsString('Shop', $html);
        // The charges and the way back into the panel.
        $this->assertStringContainsString('9.90', $html);
        $this->assertStringContainsString('9,509.90', $html);
        $this->assertStringContainsString('https://arshcollection.com/admin/orders', $html);

        $text = view('emails.text.admin-order-placed', [
            'order' => $order,
            'lines' => $order->items,
            'ordersUrl' => 'https://arshcollection.com/admin/orders',
        ])->render();

        $this->assertStringContainsString('Sold by: Ayesha Khan', $text);
        $this->assertStringContainsString('Sold by: Shop', $text);
        $this->assertStringContainsString('Total: 9,509.90', $text);
    }
}
