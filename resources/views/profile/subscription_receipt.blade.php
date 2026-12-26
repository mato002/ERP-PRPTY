@php($brandName = \App\Support\Property\PlatformWebsiteContent::brandNameForCurrentSite())
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Subscription receipt {{ $receipt['number'] }}</title>
    <style>
        @include('layouts.partials.print-document-css')
        *{box-sizing:border-box}body{font:14px/1.5 DejaVu Sans,Arial,sans-serif;color:#14231f;margin:0;padding:42px}.receipt{max-width:760px;margin:0 auto;border:1px solid #dbe5e0;border-radius:12px;padding:32px}.top{display:flex;justify-content:space-between;gap:24px;border-bottom:2px solid #0a8b68;padding-bottom:20px}.brand{font-size:22px;font-weight:bold;color:#08734f}.muted{color:#64746e;font-size:12px}.label{font-size:10px;text-transform:uppercase;letter-spacing:.08em;color:#64746e;font-weight:bold}h1{font-size:23px;margin:24px 0 6px}.meta{display:grid;grid-template-columns:1fr 1fr;gap:15px;margin:22px 0}.value{margin-top:4px;font-weight:bold;overflow-wrap:anywhere}table{width:100%;border-collapse:collapse;margin-top:24px}th,td{padding:11px 8px;border-bottom:1px solid #e5ece8;text-align:left}th{font-size:10px;text-transform:uppercase;color:#64746e}td:last-child,th:last-child{text-align:right}.total{text-align:right;font-size:18px;font-weight:bold;margin-top:20px}.footer{margin-top:30px;padding-top:16px;border-top:1px solid #e5ece8;color:#64746e;font-size:11px}.print{display:inline-block;margin:0 0 18px;padding:9px 14px;background:#08734f;color:white;text-decoration:none;border-radius:6px;font-weight:bold}@media print{body{padding:0}.receipt{border:0;border-radius:0}.print{display:none}}
    </style>
</head>
<body>
    <main class="receipt">
        <div class="top">
            <div><div class="brand">{{ $brandName }}</div><div class="muted">Subscription payment receipt</div></div>
            <div style="text-align:right"><div class="label">Receipt number</div><div class="value">{{ $receipt['number'] }}</div></div>
        </div>
        <h1>Payment received</h1>
        <p class="muted">This receipt confirms the subscription payment recorded for this account.</p>
        <div class="meta">
            <div><div class="label">Billed to</div><div class="value">{{ $user->name }}</div><div class="muted">{{ $user->email }}</div></div>
            <div><div class="label">Paid on</div><div class="value">{{ $receipt['paid_at'] ? \Carbon\Carbon::parse($receipt['paid_at'])->format('M j, Y H:i') : '—' }}</div></div>
            <div><div class="label">Payment method</div><div class="value">{{ str_replace('_', ' ', ucfirst($receipt['method'])) }}</div></div>
            <div><div class="label">Payment reference</div><div class="value">{{ $receipt['reference'] ?: '—' }}</div></div>
            <div><div class="label">Plan</div><div class="value">{{ $receipt['package'] }}</div><div class="muted">{{ $receipt['units'] }} managed units · {{ ucfirst($receipt['billing_term']) }}</div></div>
            <div><div class="label">Subscription period</div><div class="value">{{ $receipt['period_start'] ? \Carbon\Carbon::parse($receipt['period_start'])->format('M j, Y') : '—' }}@if($receipt['period_end']) – {{ \Carbon\Carbon::parse($receipt['period_end'])->format('M j, Y') }}@endif</div></div>
        </div>
        <table>
            <thead><tr><th>Description</th><th>Qty</th><th>Amount</th></tr></thead>
            <tbody>
                @forelse ($receipt['items'] as $item)
                    <tr><td>{{ $item['description'] ?? 'Subscription charge' }}</td><td>{{ $item['quantity'] ?? 1 }}</td><td>{{ $receipt['currency'] }} {{ number_format((float) ($item['amount'] ?? 0), 2) }}</td></tr>
                @empty
                    <tr><td>{{ $brandName }} subscription payment</td><td>1</td><td>{{ $receipt['currency'] }} {{ number_format((float) $receipt['amount'], 2) }}</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="total">Total paid: {{ $receipt['currency'] }} {{ number_format((float) $receipt['amount'], 2) }}</div>
        <div class="footer">Keep this receipt for your records. Receipt data reflects the confirmed payment stored by {{ $brandName }}.</div>
    </main>
</body>
</html>
