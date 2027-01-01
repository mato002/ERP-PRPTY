@extends('layouts.superadmin', ['title' => $title ?? 'SMS Wallets'])

@section('content')
<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold text-slate-900">SMS Wallets</h1>
            <p class="text-sm text-slate-500">Per-workspace SMS credit balances, sends, and M-Pesa top-ups.</p>
        </div>
        <div class="flex gap-2 text-sm">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-2">
                <span class="text-slate-500">Total balance</span>
                <span class="ml-2 font-semibold text-slate-900">{{ number_format((float) $totalBalance, 2) }}</span>
            </div>
        </div>
    </div>

    <form method="GET" action="{{ route('superadmin.sms_wallets') }}" data-sa-auto-filter class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-3">
        <input type="text" name="q" value="{{ $q }}" placeholder="Search workspace" class="min-w-0 rounded-lg border border-slate-200 px-3 py-2 text-sm" />
        <select name="status" class="rounded-lg border border-slate-200 px-3 py-2 text-sm">
            <option value="">All workspace types</option>
            <option value="agency" @selected($status === 'agency')>Agency</option>
            <option value="self_managed_landlord" @selected($status === 'self_managed_landlord')>Self-managed landlord</option>
        </select>
        <button type="submit" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white">Filter</button>
    </form>

    <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3">Workspace</th>
                    <th class="px-4 py-3">Type</th>
                    <th class="px-4 py-3 text-right">Balance</th>
                    <th class="px-4 py-3 text-right">Sent</th>
                    <th class="px-4 py-3 text-right">Failed</th>
                    <th class="px-4 py-3 text-right">Top-ups</th>
                    <th class="px-4 py-3 text-right">Top-up total</th>
                    <th class="px-4 py-3">Last top-up</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr class="border-t border-slate-100">
                        <td class="px-4 py-3">
                            <div class="font-medium text-slate-900">{{ $row['agent']->name }}</div>
                            <div class="text-xs text-slate-500">{{ $row['agent']->email }}</div>
                        </td>
                        <td class="px-4 py-3 text-xs">{{ $row['agent']->property_workspace_type }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ number_format($row['balance'], 2) }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ number_format($row['sent_count']) }}</td>
                        <td class="px-4 py-3 text-right tabular-nums {{ $row['failed_count'] > 0 ? 'text-rose-700' : '' }}">{{ number_format($row['failed_count']) }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ number_format($row['topup_count']) }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ number_format($row['topup_total'], 2) }}</td>
                        <td class="px-4 py-3 text-xs text-slate-500">{{ $row['last_topup_at'] ? \Illuminate\Support\Carbon::parse($row['last_topup_at'])->format('d M Y H:i') : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-8 text-center text-slate-500">No workspaces found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white">
        <div class="border-b border-slate-200 px-4 py-3">
            <h2 class="text-sm font-semibold text-slate-900">Recent M-Pesa SMS top-ups</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">When</th>
                        <th class="px-4 py-3">Workspace</th>
                        <th class="px-4 py-3">Amount</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Receipt</th>
                        <th class="px-4 py-3">Result</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recentTopups as $topup)
                        @php $meta = json_decode((string) ($topup->meta ?? ''), true) ?: []; @endphp
                        <tr class="border-t border-slate-100">
                            <td class="px-4 py-3 text-xs">{{ \Illuminate\Support\Carbon::parse($topup->created_at)->format('d M Y H:i') }}</td>
                            <td class="px-4 py-3">
                                <div class="text-sm font-medium text-slate-900">{{ $topup->workspace_name }}</div>
                                <div class="text-xs text-slate-500">{{ $topup->workspace_email ?? '' }}</div>
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ number_format((float) $topup->amount, 2) }}</td>
                            <td class="px-4 py-3 text-xs font-semibold {{ strtolower((string)$topup->status) === 'completed' ? 'text-emerald-700' : 'text-rose-700' }}">{{ strtoupper((string)$topup->status) }}</td>
                            <td class="px-4 py-3 text-xs">{{ $topup->transaction_id ?: '—' }}</td>
                            <td class="px-4 py-3 text-xs text-slate-500">{{ $topup->result_desc ?: ($meta['daraja']['result_desc'] ?? '') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">No top-ups recorded.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
