@extends('layouts.superadmin', ['title' => $title ?? 'Integration Health'])

@section('content')
<div class="space-y-4">
    <div>
        <h1 class="text-xl font-bold text-slate-900">Integration Health &amp; Webhook Logs</h1>
        <p class="text-sm text-slate-500">Inspect failed Daraja callbacks, SMS delivery failures, and workspace integration status.</p>
    </div>

    <form method="GET" action="{{ route('superadmin.integration_health') }}" data-sa-auto-filter class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-3">
        <select name="agent" class="rounded-lg border border-slate-200 px-3 py-2 text-sm">
            <option value="0">All workspaces</option>
            @foreach ($agents as $a)
                <option value="{{ $a->id }}" @selected($agentId === (int) $a->id)>{{ $a->name }}</option>
            @endforeach
        </select>
        <select name="status" class="rounded-lg border border-slate-200 px-3 py-2 text-sm">
            <option value="">All statuses</option>
            <option value="failed" @selected($status === 'failed')>Failed</option>
            <option value="completed" @selected($status === 'completed')>Completed</option>
            <option value="pending" @selected($status === 'pending')>Pending</option>
        </select>
        <button type="submit" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white">Filter</button>
    </form>

    <div class="rounded-xl border border-slate-200 bg-white">
        <div class="border-b border-slate-200 px-4 py-3">
            <h2 class="text-sm font-semibold text-slate-900">Daraja / M-Pesa callbacks</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">When</th>
                        <th class="px-4 py-3">Workspace</th>
                        <th class="px-4 py-3">Channel</th>
                        <th class="px-4 py-3">Amount</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Result code</th>
                        <th class="px-4 py-3">Result desc</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($daraja as $row)
                        <tr class="border-t border-slate-100">
                            <td class="px-4 py-3 text-xs">{{ \Illuminate\Support\Carbon::parse($row->created_at)->format('d M Y H:i') }}</td>
                            <td class="px-4 py-3 text-sm">{{ $row->workspace_name }}</td>
                            <td class="px-4 py-3 text-xs">{{ $row->channel }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ number_format((float) $row->amount, 2) }}</td>
                            <td class="px-4 py-3 text-xs font-semibold {{ strtolower((string)$row->status) === 'completed' || strtolower((string)$row->status) === 'success' ? 'text-emerald-700' : 'text-rose-700' }}">{{ strtoupper((string)$row->status) }}</td>
                            <td class="px-4 py-3 text-xs">{{ $row->result_code }}</td>
                            <td class="px-4 py-3 text-xs text-slate-500">{{ $row->result_desc }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-8 text-center text-slate-500">No callbacks recorded.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white">
        <div class="border-b border-slate-200 px-4 py-3">
            <h2 class="text-sm font-semibold text-slate-900">Failed SMS deliveries</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">When</th>
                        <th class="px-4 py-3">Workspace</th>
                        <th class="px-4 py-3">Phone</th>
                        <th class="px-4 py-3">Provider</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Error</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($smsFailures as $log)
                        <tr class="border-t border-slate-100">
                            <td class="px-4 py-3 text-xs">{{ optional($log->sent_at ?? $log->created_at)->format('d M Y H:i') }}</td>
                            <td class="px-4 py-3 text-sm">{{ $log->workspace_name }}</td>
                            <td class="px-4 py-3 text-xs">{{ $log->phone }}</td>
                            <td class="px-4 py-3 text-xs">{{ $log->provider }}</td>
                            <td class="px-4 py-3 text-xs font-semibold text-rose-700">{{ strtoupper((string) ($log->delivery_status ?: $log->status)) }}</td>
                            <td class="px-4 py-3 text-xs text-slate-500">{{ $log->error }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">No failed SMS deliveries.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="rounded-xl border border-slate-200 bg-white">
        <div class="border-b border-slate-200 px-4 py-3">
            <h2 class="text-sm font-semibold text-slate-900">Workspace bank API connections</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Workspace</th>
                        <th class="px-4 py-3">Provider</th>
                        <th class="px-4 py-3">Environment</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Last tested</th>
                        <th class="px-4 py-3">Message</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($bankConnections as $c)
                        <tr class="border-t border-slate-100">
                            <td class="px-4 py-3 text-sm">{{ $c->workspace_name }}</td>
                            <td class="px-4 py-3 text-xs">{{ $c->provider }}</td>
                            <td class="px-4 py-3 text-xs">{{ $c->environment }}</td>
                            <td class="px-4 py-3 text-xs font-semibold {{ strtolower((string)$c->status) === 'connected' || strtolower((string)$c->status) === 'active' ? 'text-emerald-700' : 'text-rose-700' }}">{{ strtoupper((string)$c->status) }}</td>
                            <td class="px-4 py-3 text-xs text-slate-500">{{ $c->last_tested_at ? $c->last_tested_at->format('d M Y H:i') : '—' }}</td>
                            <td class="px-4 py-3 text-xs text-slate-500">{{ $c->last_test_message }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">No bank API connections.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($pmFailures->isNotEmpty())
    <div class="rounded-xl border border-slate-200 bg-white">
        <div class="border-b border-slate-200 px-4 py-3">
            <h2 class="text-sm font-semibold text-slate-900">Failed property message deliveries</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">When</th>
                        <th class="px-4 py-3">Channel</th>
                        <th class="px-4 py-3">Recipient</th>
                        <th class="px-4 py-3">Reason</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($pmFailures as $d)
                        <tr class="border-t border-slate-100">
                            <td class="px-4 py-3 text-xs">{{ \Illuminate\Support\Carbon::parse($d->created_at)->format('d M Y H:i') }}</td>
                            <td class="px-4 py-3 text-xs">{{ $d->channel }}</td>
                            <td class="px-4 py-3 text-xs">{{ $d->recipient_id }}</td>
                            <td class="px-4 py-3 text-xs text-slate-500">{{ $d->failure_reason }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif
</div>
@endsection
