<!doctype html>
<html><head><meta charset="utf-8"><style>
body{font-family:DejaVu Sans,sans-serif;color:#172033;font-size:12px}h1{font-size:20px;margin:0 0 5px}h2{font-size:14px;margin:20px 0 8px}.muted{color:#64748b}.box{border:1px solid #cbd5e1;padding:12px;border-radius:6px;margin:14px 0}table{width:100%;border-collapse:collapse}th,td{border-bottom:1px solid #e2e8f0;padding:8px;text-align:left}th{background:#f1f5f9}.right{text-align:right}.total{font-size:15px;font-weight:bold}.sign{margin-top:55px;display:flex;gap:80px}.sign div{width:40%;border-top:1px solid #64748b;padding-top:6px}
</style></head><body>
<h1>Move-Out Deposit Settlement Statement</h1>
<div class="muted">Prepared {{ now()->format('d M Y') }} · Case #{{ $case->id }}</div>
<div class="box"><strong>Tenant:</strong> {{ $lease->pmTenant?->name ?? '—' }}<br><strong>Property / unit:</strong> {{ $case->unit?->property?->name ?? '—' }} / {{ $case->unit?->label ?? '—' }}<br><strong>Notice received:</strong> {{ $case->notice_received_on?->format('d M Y') ?? '—' }}<br><strong>Expected vacate date:</strong> {{ $case->vacate_on?->format('d M Y') ?? '—' }}</div>
<h2>Deposit held</h2><table><thead><tr><th>Deposit line</th><th>Refundability</th><th class="right">Paid (KES)</th></tr></thead><tbody>
@foreach ($lease->depositLines as $line)<tr><td>{{ $line->label }}</td><td>{{ $line->is_refundable ? 'Refundable' : 'Non-refundable' }}</td><td class="right">{{ number_format((float) $line->paid_amount, 2) }}</td></tr>@endforeach
<tr><th colspan="2">Total refundable deposit held</th><th class="right">{{ number_format($held, 2) }}</th></tr></tbody></table>
<h2>Itemized deductions</h2><table><thead><tr><th>Category / description</th><th>Date</th><th class="right">Amount (KES)</th></tr></thead><tbody>
@forelse ($deductions as $deduction)<tr><td>{{ ucfirst(str_replace('_', ' ', $deduction->category)) }} — {{ $deduction->description }}@if($deduction->inspection_item)<br><span class="muted">Inspection finding: {{ $deduction->inspection_item }}</span>@endif</td><td>{{ $deduction->incurred_on?->format('d M Y') ?? '—' }}</td><td class="right">{{ number_format((float) $deduction->amount, 2) }}</td></tr>@empty<tr><td colspan="3" class="muted">No approved deductions.</td></tr>@endforelse
<tr><th colspan="2">Approved deposit deductions</th><th class="right">{{ number_format($deducted, 2) }}</th></tr>
@if($case->finalUtilityInvoice)<tr><td>Outstanding final utility invoice {{ $case->finalUtilityInvoice->invoice_no }}</td><td>{{ $case->vacate_on?->format('d M Y') ?? '—' }}</td><td class="right">{{ number_format($utilityBalance, 2) }}</td></tr>@endif
<tr><th colspan="2">Total deductions / outstanding charges</th><th class="right">{{ number_format($deducted + $utilityBalance, 2) }}</th></tr></tbody></table>
<div class="box total">Net refundable: KES {{ number_format($netRefund, 2) }}<br>Balance owed: KES {{ number_format($balanceOwed, 2) }}</div>
<p class="muted">This statement records the move-out settlement calculation. A refund is complete only after its payout is separately recorded.</p>
<div class="sign"><div>Tenant signature / date</div><div>Agent / caretaker signature / date</div></div>
</body></html>
