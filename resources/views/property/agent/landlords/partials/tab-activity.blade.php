<div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-gray-800/80">
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
            <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Landlord activity and messages</h3>
            <p class="mt-1 text-xs text-slate-500">Profile changes, file uploads, and logged email/SMS delivery outcomes.</p>
        </div>
        @if (auth()->user()?->hasPmPermission('communications.manage') && ($landlord->email || $landlord->phone))
            @php $contactChannel = $landlord->email ? 'email' : 'sms'; $contactAddress = $landlord->email ?: $landlord->phone; @endphp
            <a href="{{ route('property.communications.messages', ['q' => $contactAddress, 'channel' => $contactChannel, 'to' => $contactAddress], false) }}" data-turbo-frame="property-main" class="text-xs font-semibold text-indigo-700 hover:underline">Compose message to landlord →</a>
        @else
            <a href="{{ route('property.communications.messages', [], false) }}" data-turbo-frame="property-main" class="text-xs font-semibold text-indigo-700 hover:underline">Open communications workspace →</a>
        @endif
    </div>
    <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500 dark:bg-slate-900/50"><tr><th class="px-3 py-2">When</th><th class="px-3 py-2">Event</th><th class="px-3 py-2">Details</th><th class="px-3 py-2">Status</th><th class="px-3 py-2">By</th></tr></thead>
            <tbody>
            @forelse (($activityRows ?? []) as $event)
                <tr class="border-t border-slate-100 align-top dark:border-slate-700">
                    <td class="whitespace-nowrap px-3 py-3 text-xs text-slate-500">{{ $event['at']?->format('Y-m-d H:i') ?? '—' }}</td>
                    <td class="px-3 py-3 font-medium text-slate-800 dark:text-slate-100">{{ $event['type'] }}</td>
                    <td class="max-w-xl px-3 py-3 text-xs text-slate-600 dark:text-slate-300">{{ \Illuminate\Support\Str::limit((string) $event['detail'], 240) }}</td>
                    <td class="px-3 py-3 text-xs">{{ $event['status'] }}</td>
                    <td class="px-3 py-3 text-xs text-slate-500">{{ $event['actor'] }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="px-3 py-10 text-center text-sm text-slate-500">No landlord activity or message records yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
