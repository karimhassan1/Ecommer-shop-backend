New contact message: {{ $contact->subject }}

From:     {{ $contact->name }}
Email:    {{ $contact->email }}
Subject:  {{ $contact->subject }}
Received: {{ $contact->created_at?->toDayDateTimeString() }}

{{ $contact->message }}

--
Reply to this email to answer {{ $contact->name }} directly.
