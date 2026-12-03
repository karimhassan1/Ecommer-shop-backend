Reset your password

Hi {{ $customerName }},

We received a request to reset the password for your
{!! config('shop.brand.sentence_name') !!} account. This link expires in
{{ $expiresInMinutes }} minutes.

Choose a new password:
{{ $resetUrl }}

If you didn't request a password reset, no action is needed: your password
stays unchanged.

@include('emails.text.footer')
