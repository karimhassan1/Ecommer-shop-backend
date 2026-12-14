<?php declare(strict_types=1);

namespace App\Support;

/**
 * The reference a customer quotes after sending the shipping payment.
 *
 * Shipping is prepaid: the customer sends the charge to the Easypaisa /
 * JazzCash / bank account and quotes the transaction id their payment app
 * printed, so the shop can match the money against their statement before
 * handing the parcel to the courier. Both the checkout (PlaceOrder) and the
 * order page (SubmitPaymentTransaction) accept it, so the shape is defined
 * once here: single spaces, four to sixty characters, and only the
 * characters payment apps actually print.
 */
final class TransactionId
{
    /** Shortest / longest reference accepted, in characters. */
    public const MIN = 4;

    public const MAX = 60;

    /**
     * Clean up what the customer pasted, or null when it is not usable.
     *
     * "tid 987654321012" and "EP-987654321" are fine; a screenshot pasted as
     * text (hundreds of characters) or a note full of punctuation is not.
     */
    public static function normalise(string $value): ?string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', trim($value)));

        if ($value === '' || mb_strlen($value) < self::MIN || mb_strlen($value) > self::MAX) {
            return null;
        }

        return preg_match('/^[\w\-\s\/\.#]+$/u', $value) === 1 ? $value : null;
    }
}
