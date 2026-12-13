Confirm your email

Hi {{ $customerName }},

Use the code below to verify your email address for your
{!! config('shop.brand.sentence_name') !!} account.

    VERIFICATION CODE: {{ $code }}

The code expires in {{ $expiresInMinutes }} minutes and can only be used once.

Open the verification page: {{ $verifyUrl }}

If you did not create an account, you can safely ignore this email.

@include('emails.text.footer')
