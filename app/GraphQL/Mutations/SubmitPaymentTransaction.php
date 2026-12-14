<?php declare(strict_types=1);

namespace App\GraphQL\Mutations;

use App\Models\Order;
use App\Services\MailService;
use App\Support\TransactionId;
use GraphQL\Error\UserError;
use Nodesol\LaraQL\Attributes\Mutation;

/**
 * The customer reports that they have paid, by quoting the transaction id.
 *
 * The shop hands a parcel to the courier only once the shipping charge has
 * arrived (EasyPaisa, JazzCash or bank transfer — the shop confirms it on a
 * call or WhatsApp). The customer pays, then quotes the transaction id from
 * their payment app here, and the shop matches it against their statement.
 *
 * A customer may only stamp their own order, and only while it is still
 * pending — once the parcel is with the courier the reference is history.
 * Submitting again replaces the value, so a mistyped id can be corrected;
 * every submission (new or corrected) emails the shop owner, who verifies it
 * against the statement and dispatches.
 */
#[Mutation(
    name: ' ',
    query: '@field(resolver:"SubmitPaymentTransaction") @guard',
    inputs: [
        'order_id' => 'ID! @rules(apply:["required"])',
        'transaction_id' => 'String! @rules(apply:["required","min:4","max:60"])',
    ],
    return_type: 'Order!',
)]
class SubmitPaymentTransaction
{
    public function __construct(private readonly MailService $mail) {}

    /** @param array{} $args */
    public function __invoke($root, array $args)
    {
        $order = Order::query()->find($args['order_id']);

        // Not found and not yours read identically, so one customer can never
        // probe another customer's order ids.
        if (! $order || (int) $order->user_id !== (int) auth()->id()) {
            throw new UserError('Order not found.');
        }

        if ($order->status !== Order::STATUS_PENDING) {
            throw new UserError(
                'This order is already on its way, so the payment reference can no longer be changed.'
            );
        }

        $transactionId = TransactionId::normalise((string) $args['transaction_id']);

        if ($transactionId === null) {
            throw new UserError('Please enter the transaction id from your payment app.');
        }

        $previous = $order->transaction_id;

        $order->transaction_id = $transactionId;
        $order->save();

        // The owner verifies the id against the statement and dispatches —
        // tell them right away, also when the customer corrected an earlier
        // reference (the stale one travels along in the mail).
        $this->mail->sendPaymentSubmitted($order, $previous);

        return $order;
    }
}
