<h1>Vehicle Health Check</h1>
<p>{{ $job->dealer->name }} · Job #{{ $job->number }} · {{ $job->registration }}</p>
<p>{{ $check->name }} · Completed {{ $check->completed_at }}</p>
<table style="width: 100%; border-collapse: collapse;" cellpadding="6" border="1">
    <thead><tr><th>Section</th><th>Item</th><th>Condition</th><th>Notes</th></tr></thead>
    <tbody>
        @foreach ($items as $item)
            <tr>
                <td>{{ ($item['section'] ?? '') ?: 'General' }}</td>
                <td>{{ $item['title'] }}</td>
                <td>{{ match ($item['severity'] ?? '') { 'green' => 'Good', 'amber' => 'Advisory', 'red' => 'Urgent', default => 'Unchecked' } }}</td>
                <td>{{ $item['note'] ?? '' }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
