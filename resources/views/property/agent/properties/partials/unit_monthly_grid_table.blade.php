<div class="overflow-x-auto">
    <table class="min-w-full border-collapse text-[11px] [&_th]:border [&_th]:border-slate-200 [&_td]:border [&_td]:border-slate-200">
        <thead class="bg-slate-50 text-left font-semibold uppercase tracking-wide text-slate-600">
            <tr>
                <th class="px-2 py-2 sticky left-0 top-0 bg-slate-50 z-20">Unit</th>
                <th class="px-2 py-2">Tenant</th>
                @foreach ($monthKeys as $ym)
                    <th class="px-2 py-2 text-right whitespace-nowrap">{{ \Illuminate\Support\Carbon::createFromFormat('Y-m', $ym)->format('M') }}</th>
                @endforeach
                <th class="px-2 py-2 text-right bg-slate-100">Year</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($unitMonths as $unit)
                <tr class="border-t border-slate-100">
                    <td class="px-2 py-1.5 font-medium text-slate-900 sticky left-0 bg-white z-10 whitespace-nowrap">{{ $unit['unit_label'] ?? '—' }}</td>
                    <td class="px-2 py-1.5 text-slate-600 whitespace-nowrap max-w-[10rem] truncate">{{ $unit['tenant_name'] ?? '—' }}</td>
                    @foreach ($monthKeys as $ym)
                        @php
                            $cell = $unit['months'][$ym] ?? ['billed' => 0, 'received' => 0];
                            $billed = (float) ($cell['billed'] ?? 0);
                            $received = (float) ($cell['received'] ?? 0);
                        @endphp
                        <td class="px-2 py-1 text-right tabular-nums">
                            @if ($billed <= 0.009 && $received <= 0.009)
                                <span class="text-slate-400">—</span>
                            @else
                                <div>{{ $billed > 0.009 ? number_format($billed, 0) : '—' }}</div>
                                <div class="text-teal-700">{{ $received > 0.009 ? number_format($received, 0) : '—' }}</div>
                            @endif
                        </td>
                    @endforeach
                    <td class="px-2 py-1 text-right tabular-nums bg-slate-50 font-semibold">
                        <div>{{ number_format((float) ($unit['year_billed'] ?? 0), 0) }}</div>
                        <div class="text-teal-800">{{ number_format((float) ($unit['year_received'] ?? 0), 0) }}</div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ 3 + count($monthKeys) }}" class="px-4 py-8 text-center text-slate-600">No units on this property.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
