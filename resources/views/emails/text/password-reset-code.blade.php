Reset your password

Hi {{ $customerName }},

Use the code below to choose a new password for your
{!! config('shop.brand.sentence_name') !!} account.

    PASSWORD RESET CODE: {{ $code }}

Enter this code on the reset page, pick a new password and you are done.
The code expires in {{ $expiresInMinutes }} minutes and can only be used once.

Open the reset page: {{ $resetUrl }}

Didn't request a password reset? No action is needed, your password stays
unchanged.

@include('emails.text.footer')
