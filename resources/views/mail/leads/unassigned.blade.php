<h1>{{ $heading }}</h1>

<p>{{ $messageBody }}</p>

<table>
    <tr><th align="left">Name</th><td>{{ $details->displayName() }}</td></tr>
    <tr><th align="left">Phone</th><td>{{ $details->phone ?: '-' }}</td></tr>
    <tr><th align="left">Email</th><td>{{ $details->email ?: '-' }}</td></tr>
    <tr><th align="left">Registration</th><td>{{ $details->registration ?: '-' }}</td></tr>
    <tr><th align="left">Source</th><td>{{ $details->source->label() }}</td></tr>
</table>

@if ($details->message)
    <p>{!! nl2br(e($details->message)) !!}</p>
@endif

<p><a href="{{ route('app.leads.show', $lead) }}">Open lead in H2O</a></p>
