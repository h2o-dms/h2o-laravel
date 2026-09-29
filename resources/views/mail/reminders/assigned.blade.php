<x-mail::message>
# Reminder assigned

Hello {{ $recipient->name }},

You have been assigned the reminder **{{ $reminder->title }}**.

@if($reminder->notes)
{{ $reminder->notes }}
@endif

@if($reminder->due_at)
Due: {{ $reminder->due_at->timezone(config('h2o.display_timezone'))->format('d M Y, H:i') }}
@endif

<x-mail::button :url="route('app.reminders.index')">
Open reminders
</x-mail::button>

Regards,<br>
{{ $reminder->dealer->name }}
</x-mail::message>
