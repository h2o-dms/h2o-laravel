<h1>Supplier document approval</h1>
<p>{{ \App\Invoices\IncomingInvoices::TYPES[$invoice->type] ?? 'Supplier document' }}</p>
<p>{{ $invoice->filename }}</p>
<table cellpadding="6">
    <tr><th>Approved</th><td>{{ $invoice->approved_at }} UTC</td></tr>
    @if($approvedBy)
        <tr><th>Approved by</th><td>{{ $approvedBy }}</td></tr>
    @endif
    @if($document)
        <tr><th>Record</th><td>{{ $document->label() }}</td></tr>
        <tr><th>Supplier reference</th><td>{{ $document->reference }}</td></tr>
        <tr><th>Total</th><td>{{ $document->currency }} {{ $document->gross_total }}</td></tr>
    @elseif($vehicle)
        <tr><th>Stock number</th><td>{{ $vehicle->stock_number }} · {{ $vehicle->registration }}</td></tr>
        <tr><th>Supplier reference</th><td>{{ $vehicle->supplier_reference }}</td></tr>
        <tr><th>Purchase price</th><td>{{ $vehicle->purchase_price }}</td></tr>
    @endif
</table>
@if($notes)
    <p><strong>Notes</strong><br>{!! nl2br(e($notes)) !!}</p>
@endif
