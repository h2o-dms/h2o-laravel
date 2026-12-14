<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $document }}</title>
    <style>
        :root { color-scheme: light; font-family: Arial, Helvetica, sans-serif; color: #17242a; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #eef3f4; }
        .toolbar { position: sticky; top: 0; display: flex; justify-content: flex-end; padding: 12px 24px; background: #fff; border-bottom: 1px solid #d7e0e2; }
        .toolbar button { border: 0; border-radius: 6px; padding: 10px 16px; color: #fff; background: #086575; font-weight: 700; cursor: pointer; }
        .page { width: 210mm; min-height: 297mm; margin: 20px auto; padding: 18mm 15mm; background: #fff; box-shadow: 0 8px 30px rgba(19, 42, 48, .12); }
        .header { display: flex; justify-content: space-between; gap: 24px; align-items: flex-start; padding-bottom: 8mm; border-bottom: 3px solid #086575; }
        .dealer-name { max-width: 60%; font-size: 25px; font-weight: 800; color: #04333b; }
        .document-meta { text-align: right; line-height: 1.6; }
        .document-meta h1 { margin: 0; font-size: 28px; }
        .document-meta strong { color: #086575; }
        .lead { margin: 8mm 0; padding: 5mm; border: 1px solid #d7e0e2; background: #f4f7f8; }
        .eyebrow { margin-bottom: 5px; color: #60737a; font-size: 10px; font-weight: 700; text-transform: uppercase; }
        .lead-name { font-size: 16px; font-weight: 800; }
        .lead-details { margin-top: 5px; font-size: 12px; line-height: 1.5; }
        table { width: 100%; border-collapse: collapse; }
        th { padding: 10px; color: #fff; background: #04333b; font-size: 11px; text-align: left; }
        td { padding: 10px; border-bottom: 1px solid #d7e0e2; font-size: 11px; vertical-align: top; }
        .number { text-align: right; white-space: nowrap; }
        .description strong { display: block; margin-bottom: 3px; }
        .description span { color: #52666d; white-space: pre-line; }
        .summary { display: grid; grid-template-columns: 1fr 68mm; gap: 8mm; margin-top: 8mm; }
        .note { min-height: 30mm; padding: 5mm; border: 1px solid #d7e0e2; font-size: 11px; white-space: pre-line; }
        .totals { padding: 5mm; background: #f4f7f8; }
        .totals div { display: flex; justify-content: space-between; padding: 4px 0; font-size: 12px; }
        .totals .grand { margin-top: 5px; padding-top: 10px; border-top: 1px solid #c3d0d3; font-size: 15px; font-weight: 800; }
        .finance { margin-top: 8mm; border: 1px solid #a6e1ec; background: #ebfcff; }
        .finance h2 { margin: 0; padding: 9px 12px; color: #fff; background: #20a8c1; font-size: 12px; }
        .finance-terms { display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); }
        .finance-term { padding: 12px; border-right: 1px solid #a6e1ec; }
        .finance-term:last-child { border-right: 0; }
        .finance-term span { display: block; color: #086575; font-size: 10px; font-weight: 700; }
        .finance-term strong { display: block; margin-top: 4px; font-size: 14px; }
        .footer { margin-top: 15mm; padding-top: 4mm; border-top: 1px solid #d7e0e2; color: #60737a; font-size: 10px; text-align: center; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .page { width: auto; min-height: auto; margin: 0; box-shadow: none; }
        }
    </style>
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">Print / Save PDF</button></div>
    <main class="page">
        <header class="header">
            <div class="dealer-name">{{ $dealer->name }}</div>
            <div class="document-meta">
                <h1>QUOTATION</h1>
                <strong>{{ $document }}</strong><br>
                Date: {{ ($quote->document_date ?? $quote->date)?->format('d/m/Y') }}<br>
                Salesperson: {{ $quote->createdBy?->name ?: $quote->added_by }}
            </div>
        </header>

        <section class="lead">
            <div class="eyebrow">Quotation for</div>
            <div class="lead-name">{{ $quote->lead_name }}</div>
            <div class="lead-details">
                @foreach (array_filter([
                    data_get($quote->lead_address_snapshot, 'address line 1'),
                    data_get($quote->lead_address_snapshot, 'address line 2'),
                    data_get($quote->lead_address_snapshot, 'town'),
                    data_get($quote->lead_address_snapshot, 'county'),
                    data_get($quote->lead_address_snapshot, 'postcode'),
                ]) as $addressLine)
                    {{ $addressLine }}<br>
                @endforeach
                {{ $quote->lead_email_snapshot }}
                @if ($quote->lead_email_snapshot && $quote->lead_phone_snapshot) · @endif
                {{ $quote->lead_phone_snapshot }}
            </div>
        </section>

        <table>
            <thead><tr><th>Description</th><th class="number">Qty</th><th class="number">Unit price</th><th class="number">Tax</th><th class="number">Net amount</th></tr></thead>
            <tbody>
                @foreach ($quote->quoteLines as $line)
                    <tr>
                        <td class="description"><strong>{{ $line->item_description_snapshot }}@if($line->health_severity) ({{ ucfirst($line->health_severity) }})@endif</strong><span>{{ $line->additional_description_snapshot }}</span></td>
                        <td class="number">{{ rtrim(rtrim($line->quantity, '0'), '.') }}</td>
                        <td class="number">{{ $quote->currency_code }} {{ number_format((float) $line->unit_price_net, 2) }}</td>
                        <td class="number">{{ rtrim(rtrim($line->vat_rate, '0'), '.') }}%</td>
                        <td class="number">{{ $quote->currency_code }} {{ number_format((float) $line->net_amount, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        @if ($quote->trade_in)
            <section class="finance">
                <h2>TRADE-IN · {{ $quote->trade_in['reg'] ?? '' }}</h2>
                <p>{{ $quote->trade_in['make'] ?? '' }} {{ $quote->trade_in['model'] ?? '' }} {{ $quote->trade_in['derivative'] ?? '' }}</p>
                <p>{{ $quote->trade_in['colour'] ?? '' }} · {{ $quote->trade_in['mileage'] ?? 0 }} {{ $quote->trade_in['odometer_type'] ?? 'km' }}</p>
            </section>
        @endif
        <section class="summary">
            <div class="note"><div class="eyebrow">Note</div>{{ $quote->note }}</div>
            <div class="totals">
                <div><span>Subtotal</span><strong>{{ $quote->currency_code }} {{ number_format((float) $quote->net_total, 2) }}</strong></div>
                <div><span>VAT</span><strong>{{ $quote->currency_code }} {{ number_format((float) $quote->vat_total, 2) }}</strong></div>
                <div class="grand"><span>Total</span><strong>{{ $quote->currency_code }} {{ number_format((float) $quote->gross_total, 2) }}</strong></div>
            </div>
        </section>

        @if ($quote->apr_name_snapshot && count($quote->apr_periods_snapshot ?? []))
            <section class="finance">
                <h2>HIRE PURCHASE DETAILS · {{ $quote->apr_name_snapshot }}</h2>
                <div class="finance-terms">
                    @foreach ($quote->apr_periods_snapshot as $term => $rate)
                        <div class="finance-term">
                            <span>{{ strtoupper($term) }}</span>
                            <strong>{{ $quote->currency_code }} {{ number_format((float) $quote->gross_total / 1000 * (float) $rate, 2) }} / month</strong>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        <footer class="footer">{{ data_get($dealer->quote, 'Footer Text') }}</footer>
    </main>
</body>
</html>
