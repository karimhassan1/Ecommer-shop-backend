<?php

namespace Tests\Feature;

use App\Mail\EmailVerificationCodeMail;
use App\Mail\OrderConfirmationMail;
use App\Mail\PasswordResetCodeMail;
use App\Mail\SellerOrderPlacedMail;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\CreatesCatalog;
use Tests\TestCase;

/**
 * Every customer and seller email links back to the live shop.
 *
 * The link target comes from `FRONTEND_URL`, and the config files that read it
 * each used to carry a different leftover default — one pointing at a dead
 * domain (`karimdev.site`), two at localhost — so a deployment that forgot the
 * variable silently mailed customers a "Track my order" button nobody could
 * open and a footer link to `http://localhost:9000`. The defaults are now the
 * live shop, and these tests keep them that way.
 */
class EmailLinksTest extends TestCase
{
    use CreatesCatalog;
    use RefreshDatabase;

    /** The fallbacks shipped in the config files must name the live shop. */
    public function test_the_configured_fallbacks_are_the_live_shop(): void
    {
        foreach (['config/app.php', 'config/mail.php'] as $path) {
            $contents = (string) file_get_contents(base_path($path));

            $this->assertStringNotContainsString(
                'karimdev.site',
                $contents,
                "$path still falls back to the dead domain.",
            );

            $this->assertStringNotContainsString(
                'localhost:9000',
                $contents,
                "$path still falls back to localhost.",
            );
        }
    }

    /**
     * The emails an order actually produces.
     *
     * The HTML is rendered the way Laravel will send it, so this checks the
     * real markup the customer and the seller receive — the tracking button,
     * the seller dashboard button and the brand link in the shared footer.
     */
    public function test_order_emails_link_to_the_live_shop_only(): void
    {
        $seller = User::factory()->create();
        $product = $this->clothingProduct(['seller_id' => $seller->id]);
        $variant = $this->defaultVariant($product);

        $order = Order::create([
            'user_id' => $seller->id,
            'name' => 'Buyer',
            'phone' => '03001234567',
            'email' => 'buyer@example.com',
            'province' => 'Punjab',
            'city' => 'Lahore',
            'street' => '1 Rose Ave',
            'subtotal' => 1000,
            'shipping_amount' => 0,
            'cod_fee' => 0,
            'total_amount' => 1000,
            'status' => Order::STATUS_PENDING,
            'payment_method' => Order::PAYMENT_COD,
        ]);

        $order->items()->create([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'product_name' => $product->name,
            'product_type' => $product->type,
            'quantity' => 1,
            'price' => 1000,
        ]);

        $order = $order->fresh('items.product');

        $customer = (string) (new OrderConfirmationMail($order))->render();

        // The tracking button and the footer's brand link.
        $this->assertStringContainsString(
            'https://arshcollection.com/account/orders',
            $customer,
        );
        $this->assertStringContainsString(
            'href="https://arshcollection.com"',
            $customer,
        );
        $this->assertStringNotContainsString('karimdev.site', $customer);
        $this->assertStringNotContainsString('localhost:9000', $customer);

        $sellerMail = (string) (new SellerOrderPlacedMail(
            order: $order,
            seller: $seller,
            lines: $order->items,
            sellerTotal: 1000,
        ))->render();

        $this->assertStringContainsString(
            'https://arshcollection.com/admin/orders',
            $sellerMail,
        );
        $this->assertStringNotContainsString('karimdev.site', $sellerMail);
        $this->assertStringNotContainsString('localhost:9000', $sellerMail);
    }

    /**
     * The six digit code mails point at the screen where the code is typed.
     *
     * The code alone was a dead end for anyone reading the mail on a laptop:
     * there was no hint where it belongs. The links go to the same SPA screens
     * the verification and reset flows already use.
     */
    public function test_the_code_mails_link_to_the_screens_where_the_code_is_entered(): void
    {
        $verify = (string) (new EmailVerificationCodeMail('Isabella', '957856', 15))->render();

        $this->assertStringContainsString('https://arshcollection.com/auth/verify-email', $verify);

        $reset = (string) (new PasswordResetCodeMail('Isabella', '957856', 15))->render();

        $this->assertStringContainsString('https://arshcollection.com/reset-password', $reset);
        $this->assertStringNotContainsString('localhost:9000', $verify.$reset);
        $this->assertStringNotContainsString('karimdev.site', $verify.$reset);
    }

    /**
     * A query-string URL must survive the plain text part unescaped.
     *
     * `{{ }}` rewrote the reset link's `&` into `&amp;`, so the copy-paste
     * fallback broke the moment the link carried a second parameter. The text
     * part prints the URL unescaped, and this pins it.
     */
    public function test_the_reset_link_keeps_its_query_string_in_the_text_part(): void
    {
        $resetUrl = 'https://arshcollection.com/reset-password?token=abc123&email=isabella%40example.com';

        $text = view('emails.text.reset-password', [
            'customerName' => 'Isabella',
            'resetUrl' => $resetUrl,
            'expiresInMinutes' => 60,
        ])->render();

        $this->assertStringContainsString($resetUrl, $text);
        $this->assertStringNotContainsString('&amp;', $text);
    }
}
