<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>{{ strtoupper(str_replace('_', ' ', $notice->notice_type)) }}</title>
    <style>
        @include('layouts.partials.print-document-css')
        @page{size:A4;margin:18mm}*{box-sizing:border-box}body{font-family:DejaVu Sans,sans-serif;font-size:11px;line-height:1.6;color:#182230;margin:0}.preview-tools{display:flex;justify-content:space-between;gap:10px;padding:8px;background:#f1f5f9;border:1px solid #cbd5e1;margin-bottom:14px;font:12px Arial,sans-serif}.preview-tools a,.preview-tools button{border:1px solid #cbd5e1;background:white;color:#1e293b;border-radius:5px;padding:5px 8px;text-decoration:none;cursor:pointer}@media print{.preview-tools{display:none}}.letterhead{display:flex;align-items:center;gap:14px;border-bottom:3px solid {{ $branding['colour'] ?? '#0f766e' }};padding-bottom:12px;margin-bottom:20px}.letterhead img{max-width:115px;max-height:55px;object-fit:contain}.company{font-size:16px;font-weight:700;color:{{ $branding['colour'] ?? '#0f766e' }}}.contact,.small{font-size:9px;color:#526173}.contact{margin-top:3px}h1{text-align:center;font-size:19px;color:{{ $branding['colour'] ?? '#0f766e' }};margin:18px 0}.box{border:1px solid #cbd5e1;padding:12px;margin:12px 0;background:#f8fafc}h2{font-size:13px;margin-top:20px;color:{{ $branding['colour'] ?? '#0f766e' }}}table{border-collapse:collapse}th{background:#f1f5f9;text-align:left}td,th{border:1px solid #cbd5e1;padding:6px}.sign{margin-top:54px;border-top:1px solid #475569;width:48%;padding-top:8px}
    </style>
</head>
<body>
<div class="preview-tools">Notice preview <span>@if(auth()->user()?->hasPmPermission('settings.manage'))<a href="{{ route('property.settings.system_setup.templates') }}">Adjust default wording</a> <a href="{{ route('property.settings.branding') }}">Adjust branding</a>@endif <button onclick="window.print()">Print / save PDF</button></span></div>
<header class="letterhead">
    @if (!empty($branding['logo_src']))<img src="{{ $branding['logo_src'] }}" alt="">@endif
    <div><div class="company">{{ $branding['company_name'] ?? config('app.name') }}</div><div class="contact">{{ $branding['contact_line'] ?? '' }}</div>@if(filled($branding['document_header_note'] ?? ''))<div class="contact" style="white-space:pre-line">{{ $branding['document_header_note'] }}</div>@endif</div>
</header>
<h1>{{ strtoupper(str_replace('_', ' ', $notice->notice_type)) }}</h1>
<p><strong>Date:</strong> {{ optional($notice->effective_date)->format('d M Y') ?? $generatedAt->format('d M Y') }}</p>
<p><strong>To:</strong> {{ $tenant?->name ?? 'Tenant' }}<br><strong>Premises:</strong> {{ $unit?->property?->name ?? '—' }} / {{ $unit?->label ?? '—' }}<br><strong>Phone / email:</strong> {{ $tenant?->phone ?? '—' }} / {{ $tenant?->email ?? '—' }}</p>
<div class="box"><strong>Notice:</strong><br>{{ $notice->notes ?: ($arrears > 0 ? 'Our account records show outstanding rent or other charges. Please settle the amount below by the response date or contact the property manager to agree a resolution.' : 'Please contact the property manager regarding this notice.') }}<br><br><strong>Notice period:</strong> {{ $notice->notice_period_days !== null ? $notice->notice_period_days.' days' : 'As stated in the tenancy agreement' }}<br><strong>Effective:</strong> {{ optional($notice->effective_date)->format('d M Y') ?? '—' }}<br><strong>Expiry / response date:</strong> {{ optional($notice->expiry_date)->format('d M Y') ?? optional($notice->due_on)->format('d M Y') ?? '—' }}</div>
<h2>Account position</h2><p>Outstanding invoiced balance at generation: <strong>KES {{ number_format($arrears, 2) }}</strong>.</p>
@if ($invoices->isNotEmpty())
    <table width="100%"><tr><th>Invoice</th><th>Due date</th><th>Outstanding (KES)</th></tr>@foreach ($invoices as $invoice)<tr><td>{{ $invoice->invoice_no }}</td><td>{{ optional($invoice->due_date)->format('d M Y') }}</td><td>{{ number_format((float) $invoice->balanceDue(), 2) }}</td></tr>@endforeach</table>
@endif
<p>Please contact the managing agency promptly if you believe the account or the facts stated above are incorrect.</p>
<div class="sign">For the landlord / managing agent</div>
<p class="small">Generated {{ $generatedAt->format('d M Y H:i') }}. Notice record status: {{ strtoupper(str_replace('_', ' ', $notice->status)) }}.</p>
@if(filled($branding['footer_note'] ?? ''))<p class="small" style="white-space:pre-line;border-top:1px solid #cbd5e1;padding-top:8px">{{ $branding['footer_note'] }}</p>@endif
</body>
</html>
