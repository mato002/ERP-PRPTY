<!doctype html>
<html><head><meta charset="utf-8"><style>
body{font-family:DejaVu Sans,sans-serif;font-size:11px;line-height:1.55;color:#182230}h1{text-align:center;font-size:20px;margin:0 0 24px}h2{font-size:13px;border-bottom:1px solid #94a3b8;padding-bottom:4px;margin-top:20px}.meta{color:#526173}.box{border:1px solid #cbd5e1;padding:12px;margin:10px 0}.sign{margin-top:52px;display:flex;justify-content:space-between}.line{border-top:1px solid #475569;width:42%;padding-top:7px}.small{font-size:9px;color:#526173}
</style></head><body>
<h1>RESIDENTIAL TENANCY AGREEMENT</h1>
<p>This agreement records the tenancy terms entered in the agency property management workspace as at {{ $generatedAt->format('d M Y') }}.</p>
<h2>Parties and premises</h2>
<div class="box"><strong>Tenant:</strong> {{ $tenant?->name ?? '—' }}<br><strong>National ID:</strong> {{ $tenant?->national_id ?? '—' }}<br><strong>Phone:</strong> {{ $tenant?->phone ?? '—' }}<br><strong>Email:</strong> {{ $tenant?->email ?? '—' }}</div>
<div class="box"><strong>Landlord(s):</strong> {{ $landlordNames->isNotEmpty() ? $landlordNames->implode(', ') : 'As recorded by the agency' }}<br><strong>Managing agent:</strong> {{ config('app.name') }}<br><strong>Premises:</strong> @foreach($units as $unit){{ $unit->property?->name }} / {{ $unit->label }}@if(!$loop->last); @endif @endforeach</div>
<h2>Term and rent</h2>
<p><strong>Commencement:</strong> {{ optional($lease->start_date)->format('d M Y') ?? '—' }} &nbsp; <strong>Expiry:</strong> {{ optional($lease->end_date)->format('d M Y') ?? 'Ongoing' }}</p>
<p><strong>Monthly rent:</strong> KES {{ number_format((float) $lease->monthly_rent, 2) }} &nbsp; <strong>Due day:</strong> {{ $lease->rent_due_day ?? 'As agreed' }}</p>
@if($lease->rentTerms->isNotEmpty())<h2>Rent schedule</h2><table width="100%" cellspacing="0" cellpadding="5" border="1"><tr><th>Effective from</th><th>Monthly rent (KES)</th><th>Escalation</th></tr>@foreach($lease->rentTerms as $term)<tr><td>{{ optional($term->effective_from)->format('d M Y') }}</td><td>{{ number_format((float)$term->monthly_rent,2) }}</td><td>{{ $term->escalation_percent ? number_format((float)$term->escalation_percent,2).'%' : '—' }}</td></tr>@endforeach</table>@endif
<h2>Deposit and account position</h2><p><strong>Rent deposit recorded:</strong> KES {{ number_format((float)($lease->deposit_amount ?? 0),2) }}</p>
@if($lease->depositLines->isNotEmpty())<table width="100%" cellspacing="0" cellpadding="5" border="1"><tr><th>Deposit</th><th>Expected (KES)</th><th>Paid (KES)</th></tr>@foreach($lease->depositLines as $depositLine)<tr><td>{{ $depositLine->label ?? $depositLine->deposit_type ?? 'Deposit' }}</td><td>{{ number_format((float)($depositLine->expected_amount ?? 0),2) }}</td><td>{{ number_format((float)($depositLine->paid_amount ?? 0),2) }}</td></tr>@endforeach</table>@endif
<p><strong>Tenant arrears at generation:</strong> KES {{ number_format($arrears,2) }}</p>
@if($invoices->isNotEmpty())<table width="100%" cellspacing="0" cellpadding="5" border="1"><tr><th>Open invoice</th><th>Due date</th><th>Outstanding (KES)</th></tr>@foreach($invoices as $invoice)<tr><td>{{ $invoice->invoice_no }}</td><td>{{ optional($invoice->due_date)->format('d M Y') }}</td><td>{{ number_format((float)$invoice->balanceDue(),2) }}</td></tr>@endforeach</table>@endif
<h2>Agreement terms</h2><p>The tenant shall pay rent and agreed utilities by the due date, use the premises for the agreed purpose, keep the premises in reasonable condition, report maintenance issues promptly, and return the premises and keys at the end of the tenancy. The landlord or agent shall maintain the premises and account for rent and deposits received. Any variation should be recorded in writing and signed by the parties.</p>
<p>Additional agreed terms: {{ $lease->terms_summary ?: 'None recorded.' }}</p>
<div class="sign"><div class="line">Tenant signature / date</div><div class="line">Landlord or agent signature / date</div></div>
<p class="small">Generated {{ $generatedAt->format('d M Y H:i') }}. Review party names, rent, dates, deposit and any special terms before signing.</p>
</body></html>
