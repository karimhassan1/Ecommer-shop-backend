<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Signature
    |--------------------------------------------------------------------------
    |
    | The shop's name, how it is written in a sentence, and the address a
    | customer reaches a person at. Every transactional email uses these, and
    | the support mailbox is what the Gmail sender account forwards replies to.
    |
    */

    'name' => env('MAIL_BRAND_NAME', 'ARSH Wear & Fragrance'),

    /*
    | "ARSH" is an acronym, so it is shouted; the rest of the name is not. The
    | shop never calls itself "Wear", so the word is written as the garment
    | category it is: "wear & fragrance" (AP style does not capitalise the
    | conjunction unless a name corporate chose to).
    */
    'sentence_name' => env('MAIL_BRAND_SENTENCE_NAME', 'ARSH wear & fragrance'),

    'support_email' => env('MAIL_SUPPORT_EMAIL', 'arshwareandfragrance@gmail.com'),

    /*
    |--------------------------------------------------------------------------
    | Deliverability
    |--------------------------------------------------------------------------
    |
    | A .pk mailbox cannot pass DMARC, so it is never the From address: the
    | domain that sends must be a domain we can publish SPF, DKIM and DMARC for
    | (see README-API.md, "Stopping mail from landing in spam").
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Replies
    |--------------------------------------------------------------------------
    |
    | Where a customer's answer should land. This is deliberately *not* a key
    | named `reply_to` under config/mail.php: Laravel turns that key into a
    | mailer-level global and then adds it to every message as well, which put
    | two identical Reply-To headers on each mail (a duplicate header is a
    | filter signal in its own right).
    |
    | Leaving it empty means no Reply-To at all, except the contact form, whose
    | reply rightly belongs to the customer who wrote in.
    |
    */

    'reply_to_address' => env('MAIL_REPLY_TO_ADDRESS'),

    'reply_to_name' => env('MAIL_REPLY_TO_NAME', env('MAIL_BRAND_NAME', 'ARSH Wear & Fragrance')),

    // Whether a date may be appended to the subject when a customer is sent the
    // same mail twice ("... (12 Mar 2026)"), so a resend is not byte identical
    // to the message the mailbox already has and can be threaded instead of
    // filtered as bulk.
    'date_suffix' => (bool) env('MAIL_SUBJECT_DATE_SUFFIX', true),

];
