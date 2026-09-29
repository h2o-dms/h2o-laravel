<x-mail::message>
# New chat message

Hello {{ $recipient->name }},

You have a new message in **{{ $message->conversation->title }}** from {{ $message->author?->name ?: 'H2O' }}.

@if($message->type === 'text' && $message->content)
> {{ str($message->content)->limit(200) }}
@else
An attachment was sent.
@endif

<x-mail::button :url="route('app.chat.index')">
Open chat
</x-mail::button>

Regards,<br>
{{ $message->conversation->dealer->name }}
</x-mail::message>
