<x-property.workspace title="Export Center" subtitle="Background reports, download history, and expiry status." :stats="[]" :columns="[]">
    @if (session('success'))
        <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800" role="status">{{ session('success') }}</div>
    @endif
    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-200 px-5 py-4">
            <h2 class="font-semibold text-slate-900">Your reports</h2>
            <p class="mt-1 text-sm text-slate-500">Ready files are available for seven days.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Report</th><th class="px-5 py-3">Format</th><th class="px-5 py-3">Filters</th><th class="px-5 py-3">Status</th><th class="px-5 py-3">Requested</th><th class="px-5 py-3">Expires</th><th class="px-5 py-3">Action</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($exports as $export)
                        <tr>
                            <td class="px-5 py-3 font-medium text-slate-900">{{ $export->title }}</td>
                            <td class="px-5 py-3 uppercase">{{ $export->format }}</td>
                            <td class="max-w-sm truncate px-5 py-3 text-slate-600">{{ collect($export->filters ?? [])->except(['_token', 'page', 'export'])->map(fn ($v, $k) => $k.': '.(is_array($v) ? implode(', ', $v) : $v))->implode(' · ') ?: 'All records' }}</td>
                            <td class="px-5 py-3 capitalize">{{ $export->status }}@if($export->status === 'failed' && $export->failure_reason)<span class="ml-1 text-rose-600" title="{{ $export->failure_reason }}">ⓘ</span>@endif</td>
                            <td class="px-5 py-3">{{ $export->created_at->format('d M Y H:i') }}</td>
                            <td class="px-5 py-3">{{ $export->expires_at->format('d M Y H:i') }}</td>
                            <td class="px-5 py-3">@if($export->status === 'ready' && $export->expires_at->isFuture())<a class="font-semibold text-emerald-700 hover:underline" href="{{ route('property.exports.download', $export) }}">Download</a>@else<span class="text-slate-400">—</span>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-5 py-10 text-center text-slate-500">No background exports yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-200 px-5 py-3">{{ $exports->links() }}</div>
    </section>
</x-property.workspace>
