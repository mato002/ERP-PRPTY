<section class="mt-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h3 class="text-sm font-semibold text-slate-900">Lease documents</h3>
            <p class="mt-1 text-xs text-slate-500">Store a signed lease, addendum, or other supporting document. Files are private to this workspace.</p>
        </div>
        <form method="post" action="{{ route('property.leases.documents.store', $lease, false) }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2">
            @csrf
            <input type="file" name="document" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" required class="max-w-xs text-xs text-slate-600" />
            <button type="submit" class="rounded-lg bg-indigo-600 px-3 py-2 text-xs font-semibold text-white hover:bg-indigo-700">Upload document</button>
            @error('document')<p class="w-full text-xs text-red-600">{{ $message }}</p>@enderror
        </form>
    </div>
    <div class="mt-3 divide-y divide-slate-100">
        @forelse ($lease->documents as $document)
            <div class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
                <div class="min-w-0">
                    <p class="truncate font-medium text-slate-800">{{ $document->file_name }}</p>
                    <p class="text-xs text-slate-500">{{ number_format($document->size_bytes / 1024, 0) }} KB · {{ $document->created_at?->format('Y-m-d H:i') }}</p>
                </div>
                <a href="{{ route('property.leases.documents.download', [$lease, $document], false) }}" class="text-xs font-semibold text-indigo-700 hover:underline">Download</a>
            </div>
        @empty
            <p class="py-3 text-xs text-slate-500">No lease documents have been uploaded.</p>
        @endforelse
    </div>
</section>
