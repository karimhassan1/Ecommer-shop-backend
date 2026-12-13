Reset your password

Hi {{ $customerName }},

We received a request to reset the password for your
{!! config('shop.brand.sentence_name') !!} account. This link expires in
{{ $expiresInMinutes }} minutes.

Choose a new password:
{{-- The URL is printed unescaped on purpose: this is a text/plain part, so the
     query string must reach the reader as "?token=…&email=…" and not as
     "&amp;", or a copy-pasted link breaks. --}}
{!! $resetUrl !!}

If you didn't request a password reset, no action is needed: your password
stays unchanged.

@include('emails.text.footer')
