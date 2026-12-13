<?php declare(strict_types=1);

namespace App\GraphQL\Mutations;

use App\Models\Order;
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
 * Submitting again replaces the value, so a mistyped id can be corrected.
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

        $transactionId = $this->normalised((string) $args['transaction_id']);

        if ($transactionId === '') {
            throw new UserError('Please enter the transaction id from your payment app.');
        }

        $order->transaction_id = $transactionId;
        $order->save();

        return $order;
    }

    /**
     * Tidy what the customer pasted: single spaces, nothing weird at the ends.
     *
     * Payment apps print ids like "TID 987654321012" or "EP-987654321", so
     * letters, digits, spaces and a few separators are accepted — anything
     * longer than sixty characters is a screenshot pasted as text, not an id.
     */
    protected function normalised(string $transactionId): string
    {
        $transactionId = trim(preg_replace('/\s+/u', ' ', $transactionId));

        if ($transactionId === '' || strlen($transactionId) < 4 || strlen($transactionId) > 60) {
            return '';
        }

        if (preg_match('/^[\w\-\s\/\.#]+$/u', $transactionId) !== 1) {
            return '';
        }

        return $transactionId;
    }
}
