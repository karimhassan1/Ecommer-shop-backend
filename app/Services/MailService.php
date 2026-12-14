<?php

namespace App\Services;

use App\Jobs\SendTransactionalEmail;
use App\Mail\AdminOrderPlacedMail;
use App\Mail\ContactMessageMail;
use App\Mail\OrderConfirmationMail;
use App\Mail\OrderStatusChangedMail;
use App\Mail\PasswordResetCodeMail;
use App\Mail\PasswordResetMail;
use App\Mail\PaymentSubmittedMail;
use App\Mail\SellerOrderPlacedMail;
use App\Mail\SellerOrderStatusMail;
use App\Mail\WelcomeMail;
use App\Models\ContactMessage;
use App\Models\Order;
use App\Models\User;
use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Throwable;

/**
 * Central place where every transactional email is sent from.
 *
 * Mail is always queued (see App\Jobs\SendTransactionalEmail) so an API call
 * never waits on SMTP, and a mail failure can never break a checkout or a
 * sign-up: the customer's request has already been answered by the time the
 * worker tries to deliver.
 */
class MailService
{
    public function __construct(
        private readonly SettingService $settings,
    ) {}

    public function sendWelcome(User $user): void
    {
        $this->send($user->email, new WelcomeMail(
            customerName: $user->name,
            shopUrl: rtrim((string) config('app.frontend_url'), '/'),
        ));
    }

    /**
     * Send the password reset link, returns the broker status string.
     *
     * @deprecated The shop resets passwords with a six digit code
     *             (see PasswordResetCodeService). Kept because the Laravel
     *             broker is still wired in `AppServiceProvider`.
     */
    public function sendPasswordResetLink(string $email): string
    {
        $user = User::whereEmail($email)->first();

        if (! $user) {
            // Do not leak which addresses are registered.
            return Password::RESET_LINK_SENT;
        }

        $token = $this->passwordBroker()->createToken($user);

        $this->send($user->email, new PasswordResetMail(
            customerName: $user->name,
            resetUrl: $this->resetUrl($user, $token),
            expiresInMinutes: (int) config('auth.passwords.users.expire', 60),
        ));

        return Password::RESET_LINK_SENT;
    }

    /**
     * Send the six digit password reset code.
     *
     * The code is generated and stored by PasswordResetCodeService; this only
     * delivers it, so the mail never has to know how the code is kept.
     */
    public function sendPasswordResetCode(User $user, string $code, int $expiresInMinutes = 15): void
    {
        $this->send($user->email, new PasswordResetCodeMail(
            customerName: $user->name,
            code: $code,
            expiresInMinutes: $expiresInMinutes,
        ));
    }

    public function sendOrderConfirmation(Order $order): void
    {
        if (! $order->email) {
            return;
        }

        $this->send($order->email, new OrderConfirmationMail(
            order: $order,
            payment: $this->paymentInstructions(),
        ));

        // The owner is told about the whole order and every seller whose
        // products are in the basket about their part. When the owner and a
        // seller share one address, the owner's summary is the single mail
        // that inbox receives — see sendSellerOrderNotifications.
        $this->sendSellerOrderNotifications(
            $order,
            skipEmail: $this->sendAdminOrderNotification($order),
        );
    }

    /**
     * Tell the owner the customer says they have paid.
     *
     * The transaction id quoted here is what the owner matches against the
     * EasyPaisa / JazzCash / bank statement before dispatching. `$previous`
     * is set when the customer corrected an earlier id, so the owner knows
     * which reference is stale.
     */
    public function sendPaymentSubmitted(Order $order, ?string $previous = null): void
    {
        $recipient = $this->adminRecipient();

        if ($recipient === null) {
            return;
        }

        $this->send($recipient, new PaymentSubmittedMail($order, $previous));
    }

    /**
     * The accounts a customer can send the shipping charge to.
     *
     * Shipping is prepaid: the shop confirms the payment on a call or
     * WhatsApp and only then hands the parcel to the courier, so every
     * receipt carries the accounts and the flow spelled out for the
     * customer. Only the channels the shop has switched on are listed.
     *
     * @return array{easypaisa: ?string, jazzcash: ?string, bank: ?string}
     */
    protected function paymentInstructions(): array
    {
        return [
            'easypaisa' => $this->settings->bool('wallet_enabled')
                ? $this->settings->get('wallet_number')
                : null,
            'jazzcash' => $this->settings->bool('wallet_enabled')
                ? $this->settings->get('jazzcash_number')
                : null,
            'bank' => $this->settings->bool('bank_enabled')
                ? $this->settings->get('bank_details')
                : null,
        ];
    }

    /**
     * Tell the shop owner (`ADMIN_EMAIL`) that an order was placed.
     *
     * This is the one copy that always shows the *whole* order — every line,
     * whoever sells it, plus the charges and the payment method — because the
     * owner answers for the shop as a whole. It also covers lines that have
     * no seller at all (shop owned products), which no seller mail reports.
     *
     * Returns the address the summary went to, normalised, so the seller
     * notifications can stand down for that inbox; null when the shop did
     * not configure an owner address.
     */
    public function sendAdminOrderNotification(Order $order): ?string
    {
        $recipient = $this->adminRecipient();

        if ($recipient === null) {
            return null;
        }

        $this->send($recipient, new AdminOrderPlacedMail($order));

        return $recipient;
    }

    /**
     * Tell each seller that one of their products was ordered.
     *
     * A single order can span several sellers, so the lines are grouped by
     * product owner and each seller receives only their own lines plus the
     * shipping address — never the whole basket.
     *
     * `$skipEmail` is the address that has already been told about the order
     * (the owner's copy, see sendAdminOrderNotification): when the owner and
     * a seller are the same person — one inbox wearing two hats — the owner's
     * summary stands in for the seller's copy instead of doubling it. The
     * same guard keeps two seller accounts that share an address from each
     * receiving the other's notice.
     */
    public function sendSellerOrderNotifications(Order $order, ?string $skipEmail = null): void
    {
        $order->loadMissing('items.product.seller');

        /** @var \Illuminate\Support\Collection<int, \App\Models\OrderItem> $lines */
        $lines = $order->items->filter(
            fn ($line): bool => $line->product?->seller_id !== null
        );

        $alreadyNotified = $skipEmail === null ? [] : [$skipEmail];

        foreach ($lines->groupBy(fn ($line): int => (int) $line->product->seller_id) as $sellerId => $sellerLines) {
            $seller = $sellerLines->first()->product->seller;

            if (! $seller || ! $seller->email) {
                continue;
            }

            // Comparison is on the normalised address; the mail itself still
            // goes to the address exactly as the account holds it.
            $recipient = mb_strtolower(trim($seller->email));

            if (in_array($recipient, $alreadyNotified, true)) {
                continue;
            }

            $alreadyNotified[] = $recipient;

            $this->send($seller->email, new SellerOrderPlacedMail(
                order: $order,
                seller: $seller,
                lines: $sellerLines->values(),
                sellerTotal: (float) $sellerLines->sum(
                    fn ($line): float => (float) $line->line_total
                ),
            ));
        }
    }

    /**
     * The owner's address, normalised for comparison, or null when the shop
     * did not configure one (`ADMIN_EMAIL`).
     */
    protected function adminRecipient(): ?string
    {
        $recipient = mb_strtolower(trim((string) config('app.admin_email')));

        return $recipient !== '' ? $recipient : null;
    }

    public function sendOrderStatusChanged(Order $order, string $previousStatus): void
    {
        if ($order->email) {
            $this->send($order->email, new OrderStatusChangedMail($order, $previousStatus));
        }

        // The sellers of the products in the order need to know as well: they
        // are the ones who ship and they see the same order in their panel.
        $order->loadMissing('items.product.seller');

        $sellers = $order->items
            ->map(fn ($line) => $line->product?->seller)
            ->filter()
            ->unique('id');

        foreach ($sellers as $seller) {
            if (! $seller->email) {
                continue;
            }

            $this->send($seller->email, new SellerOrderStatusMail(
                order: $order,
                seller: $seller,
                lines: $order->items->filter(
                    fn ($line): bool => (int) $line->product?->seller_id === (int) $seller->id
                )->values(),
                previousStatus: $previousStatus,
            ));
        }
    }

    /**
     * Forward a storefront contact form submission to the shop owner.
     */
    public function sendContactNotification(ContactMessage $contact): void
    {
        $recipient = (string) config('app.admin_email');

        if ($recipient === '') {
            return;
        }

        $this->send($recipient, new ContactMessageMail($contact));
    }

    public function verificationUrl(User $user): string
    {
        $frontend = rtrim((string) config('app.frontend_url'), '/');

        return $frontend.'/auth/verify-email';
    }

    protected function resetUrl(User $user, string $token): string
    {
        $frontend = rtrim((string) config('app.frontend_url'), '/');

        return $frontend.'/reset-password?'.http_build_query([
            'token' => $token,
            'email' => $user->getEmailForPasswordReset(),
        ]);
    }

    protected function passwordBroker(): PasswordBroker
    {
        return Password::broker();
    }

    /**
     * Hand a mailable to the queue.
     *
     * Nothing here talks to an SMTP server: the job is pushed and the API
     * returns immediately, so a slow or unreachable mail host can no longer
     * stall registration, checkout or a contact form submission. The mail is
     * delivered by a queue worker (`php artisan queue:work`).
     *
     * Returns false only when the message could not even be queued (for
     * example no queue driver is configured).
     */
    protected function send(string $to, object $mailable): bool
    {
        try {
            SendTransactionalEmail::dispatch($to, $mailable);

            return true;
        } catch (Throwable $exception) {
            Log::warning('Transactional email could not be queued.', [
                'to' => $to,
                'mailable' => $mailable::class,
                'error' => $exception->getMessage(),
            ]);

            return false;
        }
    }
}
