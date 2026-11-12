{!! \App\Mail\EmailMessage::plainText($welcomeMessage) !!}

Login email: {{ $loginEmail }}
Temporary password: {{ $temporaryPassword }}

You will be asked to choose a new password the first time you sign in.

Sign in to H2O: {{ $loginUrl }}

The H2O team
