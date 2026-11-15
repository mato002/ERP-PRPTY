<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Vendor quote response</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 p-4 text-slate-900 sm:p-8">
    <main class="mx-auto max-w-2xl rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8">
        <h1 class="text-xl font-semibold">Request for quote #{{ $rfq->id }}</h1>
        <p class="mt-1 text-sm text-slate-600">{{ $rfq->context['property_unit'] ?? 'Property not specified' }} · Deadline: {{ $rfq->context['deadline'] ?? 'Not specified' }}</p>
        <section class="mt-5 rounded-xl bg-slate-50 p-4"><h2 class="font-semibold">Scope</h2><p class="mt-2 whitespace-pre-line text-sm">{{ $rfq->notes }}</p>
            @if (!empty($rfq->context['access_notes']))<p class="mt-3 text-sm"><strong>Access notes:</strong> {{ $rfq->context['access_notes'] }}</p>@endif
        </section>
        @if (!empty($submitted))
            <div class="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-emerald-800">Your quote has been submitted. Thank you.</div>
        @else
            <form method="post" action="{{ route('property.vendors.rfq.respond.store', $token) }}" class="mt-5 space-y-4">
                @csrf
                @if ($errors->any())<div class="rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>@endif
                <label class="block text-sm font-medium">Quote amount (KES)<input required type="number" min="0.01" step="0.01" name="amount" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2"></label>
                <label class="block text-sm font-medium">Lead time (days)<input type="number" min="0" name="lead_time_days" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2"></label>
                <label class="block text-sm font-medium">Warranty<textarea name="warranty" rows="2" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2"></textarea></label>
                <label class="block text-sm font-medium">Quote details<textarea name="notes" rows="4" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2"></textarea></label>
                <button class="rounded-xl bg-blue-700 px-4 py-2 font-semibold text-white">Submit quote</button>
            </form>
        @endif
    </main>
</body>
</html>
