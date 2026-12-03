{{--
    The text alternative of the footer.

    Names are printed with {!! !!} rather than {{ }} on purpose: this is a
    text/plain part, not HTML, so "ARSH wear & fragrance" must reach the reader
    as written and not as "ARSH wear &amp; fragrance".
--}}
{!! config('shop.brand.sentence_name') !!}
Support: {{ config('shop.brand.support_email') }}
{{ rtrim(config('shop.brand.frontend_url') ?: config('mail.branding.frontend_url'), '/') }}

--
Copyright {{ date('Y') }} {!! config('shop.brand.sentence_name') !!}. All rights reserved.
