Welcome aboard, {{ $customerName }}

Thanks for creating an account at {!! config('shop.brand.sentence_name') !!}. Your
account is ready — you can now save designs, track orders and check out faster.

Start shopping: {{ $shopUrl }}

If you did not create this account you can safely ignore this email.

@include('emails.text.footer')
