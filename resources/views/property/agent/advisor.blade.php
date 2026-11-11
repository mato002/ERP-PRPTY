<x-property-layout>
    <x-slot name="header">AI advisor</x-slot>

    <x-property.page
        title="Property assistant"
        subtitle="Ask about your live portfolio. Answers use current system data and available summaries."
    >
        <div class="mx-auto flex min-h-[min(72vh,760px)] w-full max-w-4xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-gray-900">
            <div class="flex items-center gap-3 border-b border-slate-200 px-4 py-3 dark:border-slate-700 sm:px-6">
                <span class="flex h-10 w-10 items-center justify-center rounded-full bg-blue-100 text-blue-700 dark:bg-blue-950 dark:text-blue-300"><i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i></span>
                <div>
                    <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Property assistant</h2>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Portfolio answers · Kenya time</p>
                </div>
            </div>

            <div class="flex-1 space-y-5 overflow-y-auto bg-slate-50 px-4 py-5 dark:bg-slate-950 sm:px-6">
                @forelse (array_values($history ?? []) as $item)
                    <article class="space-y-3">
                        <div class="flex justify-end">
                            <p class="max-w-[85%] rounded-2xl rounded-br-md bg-blue-700 px-4 py-3 text-sm leading-relaxed text-white">{{ $item['q'] ?? '' }}</p>
                        </div>
                        <div class="flex items-start gap-2.5">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-blue-100 text-blue-700 dark:bg-blue-950 dark:text-blue-300"><i class="fa-solid fa-sparkles text-xs" aria-hidden="true"></i></span>
                            <div class="max-w-[90%] rounded-2xl rounded-tl-md border border-slate-200 bg-white px-4 py-3 text-sm leading-relaxed text-slate-700 shadow-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
                                <p>{{ $item['a'] ?? '' }}</p>
                                @if (! empty($item['at']))<p class="mt-2 text-[10px] text-slate-400">{{ $item['at'] }}</p>@endif
                            </div>
                        </div>
                    </article>
                @empty
                    <div class="flex min-h-64 flex-col items-center justify-center py-8 text-center">
                        <span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-blue-100 text-xl text-blue-700 dark:bg-blue-950 dark:text-blue-300"><i class="fa-solid fa-sparkles" aria-hidden="true"></i></span>
                        <h3 class="mt-4 text-lg font-semibold text-slate-900 dark:text-white">What would you like to know?</h3>
                        <p class="mt-1 max-w-md text-sm text-slate-500 dark:text-slate-400">Ask a question about rent, payments, vacancies, listings, or maintenance.</p>
                        <div class="mt-5 flex max-w-2xl flex-wrap justify-center gap-2">
                            @foreach ([
                                'What is outstanding in arrears?',
                                'How many unmatched payments do we have?',
                                'How many open maintenance requests do we have?',
                                'How many vacant units are there?',
                            ] as $prompt)
                                <button type="button" data-advisor-prompt="{{ $prompt }}" class="rounded-full border border-slate-200 bg-white px-3.5 py-2 text-left text-xs text-slate-600 transition hover:border-blue-300 hover:bg-blue-50 hover:text-blue-800 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-blue-950/40">{{ $prompt }}</button>
                            @endforeach
                        </div>
                    </div>
                @endforelse
            </div>

            <form method="post" action="{{ route('property.advisor.ask') }}" class="border-t border-slate-200 bg-white p-3 dark:border-slate-700 dark:bg-slate-900 sm:p-4">
                @csrf
                <label class="sr-only" for="ai-q">Message the property assistant</label>
                <div class="flex items-end gap-2 rounded-2xl border border-slate-300 bg-white p-1.5 shadow-sm focus-within:border-blue-400 focus-within:ring-2 focus-within:ring-blue-100 dark:border-slate-600 dark:bg-slate-950 dark:focus-within:ring-blue-950">
                    <textarea id="ai-q" name="question" rows="1" maxlength="2000" required @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); $el.form.requestSubmit(); }" class="min-h-11 max-h-36 flex-1 resize-y border-0 bg-transparent px-3 py-2.5 text-sm text-slate-800 outline-none ring-0 placeholder:text-slate-400 focus:border-0 focus:outline-none focus:ring-0 dark:text-slate-100" placeholder="Ask about your properties…">{{ old('question') }}</textarea>
                    <button type="submit" class="mb-0.5 flex h-10 shrink-0 items-center justify-center gap-2 rounded-xl bg-blue-700 px-3 text-xs font-semibold text-white hover:bg-blue-800" aria-label="Send question"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i><span>Send</span></button>
                </div>
                @error('question')<p class="mt-2 text-xs text-rose-600">{{ $message }}</p>@enderror
                <p class="mt-2 text-center text-[10px] text-slate-400">Property assistant · Enter to send, Shift + Enter for a new line</p>
            </form>
        </div>
    </x-property.page>
</x-property-layout>

<script>
    document.addEventListener('click', function (event) {
        const button = event.target.closest('[data-advisor-prompt]');
        if (!button) return;
        const input = document.getElementById('ai-q');
        if (!input) return;
        input.value = button.dataset.advisorPrompt || '';
        input.focus();
    });
</script>
