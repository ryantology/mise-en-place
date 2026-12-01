<x-mail::message>
# Hi {{ $user->name }},

You have been invited to {{ config('app.name') }}. Open the link below on the device you want to sign in with, then create a passkey to finish setting up your account.

<x-mail::button :url="$url">
Accept invite
</x-mail::button>

This link works once and expires in {{ $lifetimeHours }} hours. If it stops working, ask for a new one.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
