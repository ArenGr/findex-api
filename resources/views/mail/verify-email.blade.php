@component('mail::message')
# Confirm your email address

Hello {{ $user->name }},

Confirm this address to finish setting up your Findex account.

@component('mail::button', ['url' => $url])
Confirm email address
@endcomponent

The link is good for 24 hours. If you did not create a Findex account, ignore
this email and nothing will happen.

Thanks,<br>Findex
@endcomponent
