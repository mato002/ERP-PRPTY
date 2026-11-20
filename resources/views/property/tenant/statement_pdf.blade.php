<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #1f2937; font-size: 10px; }
        h1 { font-size: 20px; margin: 0 0 5px; }
        .muted { color: #64748b; }
        .summary { margin: 16px 0; padding: 10px; background: #f1f5f9; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border-bottom: 1px solid #cbd5e1; padding: 6px 5px; vertical-align: top; }
        th { text-align: left; background: #e2e8f0; }
        .num { text-align: right; white-space: nowrap; }
    </style>
</head>
<body>
    <h1>{{ $branding['company_name'] ?? config('app.name') }}</h1>
    <div class="muted">Tenant account statement</div>
    <p><strong>{{ $tenant->name }}</strong> @if($tenant->account_number) · Account {{ $tenant->account_number }} @endif<br>
        Period: {{ $from?->format('d M Y') ?? 'All time' }} to {{ $to?->format('d M Y') ?? 'Today' }}</p>
    <div class="summary">Opening balance: KES {{ number_format($openingBalance, 2) }} &nbsp; | &nbsp; Closing balance: KES {{ number_format($closingBalance, 2) }}</div>
    <table>
        <thead><tr><th>Date</th><th>Type / Ref</th><th>Description</th><th class="num">Debit (KES)</th><th class="num">Credit (KES)</th><th class="num">Balance (KES)</th></tr></thead>
        <tbody>
        @forelse($rows as $row)
            <tr>
                <td>{{ $row['date'] }}</td>
                <td>{{ $row['type'] }}<br><span class="muted">{{ $row['ref'] }}</span></td>
                <td>{{ $row['description'] }}</td>
                <td class="num">{{ $row['debit'] > 0 ? number_format($row['debit'], 2) : '—' }}</td>
                <td class="num">{{ $row['credit'] > 0 ? number_format($row['credit'], 2) : '—' }}</td>
                <td class="num">{{ number_format($row['balance'], 2) }}</td>
            </tr>
        @empty
            <tr><td colspan="6">No transactions in this period.</td></tr>
        @endforelse
        </tbody>
    </table>
</body>
</html>
