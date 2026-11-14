@php
    $branding = $branding ?? \App\Support\Property\PropertyWorkspaceBranding::documentSnapshot();
    $logoUrl = (string) (($branding['logo_url'] ?? '') ?: ($branding['company_logo_url'] ?? ''));
    $colour = $branding['colour'] ?? '#047857';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Consolidated bill {{ $group->group_no }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-50 text-slate-800">
<main class="mx-auto max-w-4xl p-4 sm:p-8">
    <article class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <header class="flex flex-wrap items-start justify-between gap-5 border-b border-slate-100 p-6 sm:p-8">
            <div>
                @if ($logoUrl !== '')<img src="{{ $logoUrl }}" class="mb-3 h-10 object-contain" alt="{{ $branding['company_name'] ?? 'Company' }} logo">@endif
                <h1 class="text-xl font-bold" style="color: {{ $colour }}">{{ $branding['company_name'] ?? 'Property Manager' }}</h1>
                <p class="mt-1 text-xs text-slate-500">{{ $branding['contact_line'] ?? '' }}</p>
                <p class="mt-5 text-xs font-semibold uppercase tracking-wide text-slate-500">Consolidated tenant bill</p>
                <p class="text-2xl font-bold">{{ $group->group_no }}</p>
                <p class="mt-1 text-sm text-slate-600">{{ $group->tenant?->name ?? 'Tenant' }} · Period {{ $group->billing_period ?: '—' }}</p>
            </div>
            <div class="text-right text-sm text-slate-600">
                <p>Issued: {{ $group->issue_date?->format('d M Y') ?: '—' }}</p>
                <p>Due: {{ $group->due_date?->format('d M Y') ?: '—' }}</p>
            </div>
        </header>

        <section class="grid gap-3 border-b border-slate-100 p-6 sm:grid-cols-3 sm:p-8">
            @foreach ([['Total billed', $totals['billed']], ['Paid', $totals['paid']], ['Balance due', $totals['due']]] as [$label, $value])
                <div class="rounded-xl bg-slate-50 p-4"><p class="text-xs uppercase tracking-wide text-slate-500">{{ $label }}</p><p class="mt-1 text-xl font-bold">{{ $workspaceCurrency }} {{ number_format($value, 2) }}</p></div>
            @endforeach
        </section>

        <section class="p-4 sm:p-8">
            <h2 class="mb-3 font-bold">Charges by unit</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead><tr class="border-b border-slate-200 text-xs uppercase text-slate-500"><th class="px-2 py-3">Invoice</th><th class="px-2 py-3">Property / unit</th><th class="px-2 py-3">Charge</th><th class="px-2 py-3 text-right">Billed</th><th class="px-2 py-3 text-right">Paid</th><th class="px-2 py-3 text-right">Balance</th></tr></thead>
                    <tbody>
                        @foreach ($group->invoices as $invoice)
                            <tr class="border-b border-slate-100">
                                <td class="px-2 py-3 font-medium">{{ $invoice->invoice_no }}</td>
                                <td class="px-2 py-3">{{ $invoice->unit?->property?->name ?? '—' }} / {{ $invoice->unit?->label ?? '—' }}</td>
                                <td class="px-2 py-3">{{ $invoice->chargeCategoryLabel() }}</td>
                                <td class="px-2 py-3 text-right">{{ number_format((float) $invoice->amount, 2) }}</td>
                                <td class="px-2 py-3 text-right">{{ number_format((float) $invoice->amount_paid, 2) }}</td>
                                <td class="px-2 py-3 text-right font-semibold">{{ number_format($invoice->balanceFloat(), 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr class="font-bold"><td colspan="3" class="px-2 py-3 text-right">Total ({{ $workspaceCurrency }})</td><td class="px-2 py-3 text-right">{{ number_format($totals['billed'], 2) }}</td><td class="px-2 py-3 text-right">{{ number_format($totals['paid'], 2) }}</td><td class="px-2 py-3 text-right">{{ number_format($totals['due'], 2) }}</td></tr></tfoot>
                </table>
            </div>
            <p class="mt-5 rounded-xl bg-blue-50 p-4 text-sm text-blue-900">This statement combines your charges for easy review. Each invoice remains separately recorded, and payments should be referenced against the relevant unit invoice.</p>
        </section>
    </article>
    <p class="mt-4 text-center text-xs text-slate-500">{{ $branding['footer_note'] ?? 'Thank you.' }}</p>
</main>
</body>
</html>
