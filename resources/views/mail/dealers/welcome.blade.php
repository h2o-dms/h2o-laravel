<x-mail::message>
<div>{!! $welcomeMessage !!}</div>

**Login email:** {{ $loginEmail }}

**Temporary password:** `{{ $temporaryPassword }}`

You will be asked to choose a new password the first time you sign in.

<x-mail::button :url="$loginUrl">
Sign in to H2O
</x-mail::button>

The H2O team
</x-mail::message>
