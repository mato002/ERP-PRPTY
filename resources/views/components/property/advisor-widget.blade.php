@php
    $advisorPath = parse_url(route('property.advisor'), PHP_URL_PATH);
    $advisorInitialMessages = collect(session('advisor_history', []))
        ->map(fn ($item) => [
            'question' => (string) ($item['q'] ?? ''),
            'answer' => (string) ($item['a'] ?? ''),
            'at' => (string) ($item['at'] ?? ''),
        ])
        ->values()
        ->all();
@endphp

<div
    data-property-assistant-widget
    class="property-print-hide"
    x-data="{
        open: @js(request()->routeIs('property.advisor')),
        loading: false,
        error: '',
        question: '',
        messages: @js($advisorInitialMessages),
        prompts: [
            'What is outstanding in arrears?',
            'How many unmatched payments do we have?',
            'How many open maintenance requests do we have?',
            'How many vacant units are there?'
        ],
        async sendQuestion() {
            const question = this.question.trim();
            if (!question || this.loading) return;
            this.loading = true;
            this.error = '';
            try {
                const response = await fetch(@js(route('property.advisor.ask')), {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({ question })
                });
                const data = await response.json();
                if (!response.ok) throw new Error(data.message || 'I could not get an answer. Please try again.');
                this.messages.push({ question: data.question, answer: data.answer, at: data.at || '' });
                this.question = '';
                this.$nextTick(() => {
                    const panel = this.$refs.messages;
                    if (panel) panel.scrollTop = panel.scrollHeight;
                    this.$refs.question?.focus();
                });
            } catch (error) {
                this.error = error instanceof Error ? error.message : 'I could not get an answer. Please try again.';
            } finally {
                this.loading = false;
            }
        }
    }"
    @keydown.escape.window="open = false"
    @turbo:frame-load.window="if (window.location.pathname === @js($advisorPath)) open = true"
    @property-assistant:open.window="open = true; $nextTick(() => $refs.question?.focus())"
>
    <div x-show="open" x-cloak x-transition.opacity @click.self="open = false" class="fixed inset-0 z-[10000] flex items-center justify-center bg-slate-950/40 p-3 sm:p-6">

    <section
        id="property-assistant-chat"
        x-show="open"
        x-cloak
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0 translate-y-2 scale-95"
        x-transition:enter-end="opacity-100 translate-y-0 scale-100"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100 translate-y-0 scale-100"
        x-transition:leave-end="opacity-0 translate-y-2 scale-95"
        class="flex w-full max-w-2xl flex-col overflow-hidden rounded-2xl border border-blue-200 bg-white shadow-2xl shadow-slate-950/25 dark:border-blue-900 dark:bg-slate-900"
        style="width: min(42rem, calc(100vw - 1.5rem)); height: min(42rem, calc(100vh - 2rem)); height: min(42rem, calc(100dvh - 2rem)); max-height: calc(100vh - 2rem); max-height: calc(100dvh - 2rem); min-height: 0;"
        role="dialog"
        aria-label="Property AI assistant"
        aria-modal="true"
    >
        <header class="flex shrink-0 items-center gap-3 bg-blue-700 px-4 py-3 text-white" style="flex: 0 0 auto;">
            <div class="flex h-10 w-10 items-center justify-center rounded-full bg-white/15 text-white">
                <i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i>
            </div>
            <div class="min-w-0 flex-1">
                <h2 class="text-sm font-semibold">Property assistant</h2>
                <p class="mt-0.5 flex items-center gap-1.5 text-[11px] text-slate-300"><span class="h-1.5 w-1.5 rounded-full bg-emerald-400"></span>Answers from your portfolio</p>
            </div>
            <button type="button" @click="open = false" class="flex h-9 w-9 items-center justify-center rounded-full text-slate-300 hover:bg-white/10 hover:text-white" aria-label="Close assistant">
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
        </header>

        <div x-ref="messages" class="min-h-0 flex-1 space-y-4 overflow-y-auto bg-blue-50/70 px-4 py-4 dark:bg-slate-950" style="flex: 1 1 0%; min-height: 0; overflow-y: auto; overscroll-behavior: contain;">
            <template x-if="messages.length === 0">
                <div class="space-y-4">
                    <div class="flex items-start gap-2.5">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-blue-100 text-blue-700 dark:bg-blue-950 dark:text-blue-300"><i class="fa-solid fa-sparkles text-xs" aria-hidden="true"></i></span>
                        <div class="max-w-[88%] rounded-2xl rounded-tl-md border border-blue-100 bg-white px-3.5 py-3 text-sm leading-relaxed text-slate-700 shadow-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
                            Hi! Ask me about arrears, payments, vacancies, or maintenance. I’ll look up the latest available portfolio totals.
                        </div>
                    </div>
                    <div class="pl-10">
                        <p class="mb-2 text-[11px] font-medium uppercase tracking-wide text-slate-500">Try one of these</p>
                        <div class="flex flex-wrap gap-2">
                            <template x-for="prompt in prompts" :key="prompt">
                            <button type="button" @click="question = prompt; $refs.question?.focus()" x-text="prompt" class="rounded-full border border-blue-200 bg-white px-3 py-1.5 text-left text-xs text-slate-600 hover:border-blue-400 hover:bg-blue-50 hover:text-blue-800 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-blue-950/40"></button>
                            </template>
                        </div>
                    </div>
                </div>
            </template>

            <template x-for="(message, index) in messages" :key="index">
                <div class="space-y-3">
                    <div class="flex justify-end">
                        <div class="max-w-[88%] rounded-2xl rounded-br-md bg-blue-700 px-3.5 py-2.5 text-sm leading-relaxed text-white" x-text="message.question"></div>
                    </div>
                    <div class="flex items-start gap-2.5">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-blue-100 text-blue-700 dark:bg-blue-950 dark:text-blue-300"><i class="fa-solid fa-sparkles text-xs" aria-hidden="true"></i></span>
                        <div class="max-w-[88%] rounded-2xl rounded-tl-md border border-blue-100 bg-white px-3.5 py-2.5 text-sm leading-relaxed text-slate-700 shadow-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200" x-text="message.answer"></div>
                    </div>
                </div>
            </template>

            <div x-show="loading" class="flex items-center gap-2.5" aria-live="polite">
                <span class="flex h-8 w-8 items-center justify-center rounded-full bg-blue-100 text-blue-700 dark:bg-blue-950 dark:text-blue-300"><i class="fa-solid fa-sparkles text-xs" aria-hidden="true"></i></span>
                <div class="rounded-2xl rounded-tl-md border border-slate-200 bg-white px-3.5 py-3 dark:border-slate-700 dark:bg-slate-900"><span class="animate-pulse text-sm text-slate-500">Checking your portfolio…</span></div>
            </div>
            <p x-show="error" x-text="error" class="rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-700 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-300" role="alert"></p>
        </div>

        <form @submit.prevent="sendQuestion()" class="shrink-0 border-t border-blue-100 bg-white p-3 dark:border-slate-700 dark:bg-slate-900" style="flex: 0 0 auto;">
            <div class="flex items-end gap-2 rounded-2xl border border-slate-300 bg-white p-1.5 shadow-sm focus-within:border-blue-400 focus-within:ring-2 focus-within:ring-blue-100 dark:border-slate-600 dark:bg-slate-950 dark:focus-within:ring-blue-950">
                <label class="sr-only" for="property-assistant-question">Message the property assistant</label>
                <textarea id="property-assistant-question" x-ref="question" x-model="question" rows="1" maxlength="2000" @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); sendQuestion(); }" placeholder="Ask about your properties…" class="max-h-28 min-h-10 flex-1 resize-y border-0 bg-transparent px-2 py-2 text-sm text-slate-800 outline-none ring-0 placeholder:text-slate-400 focus:border-0 focus:outline-none focus:ring-0 dark:text-slate-100" :disabled="loading"></textarea>
                <button type="submit" :disabled="loading || !question.trim()" class="mb-0.5 flex h-10 shrink-0 items-center justify-center gap-2 rounded-xl bg-blue-700 px-3 text-xs font-semibold text-white hover:bg-blue-800 disabled:cursor-not-allowed disabled:bg-slate-300 dark:disabled:bg-slate-700" aria-label="Send message">
                    <i class="fa-solid" :class="loading ? 'fa-spinner animate-spin' : 'fa-arrow-up'" aria-hidden="true"></i>
                    <span x-text="loading ? 'Sending' : 'Send'"></span>
                </button>
            </div>
            <p class="mt-2 text-center text-[10px] text-slate-400">Portfolio assistant · press Enter to send</p>
        </form>
    </section>
    </div>

    <button
        type="button"
        @click="open = !open; if (open) $nextTick(() => { $refs.question?.focus(); const panel = $refs.messages; if (panel) panel.scrollTop = panel.scrollHeight; })"
        x-show="!open"
        class="fixed bottom-[max(4.5rem,calc(env(safe-area-inset-bottom)+3.5rem))] right-3 z-[80] flex h-14 items-center gap-2 rounded-full bg-blue-700 px-4 text-sm font-semibold text-white shadow-lg shadow-blue-900/30 ring-2 ring-white/30 transition hover:-translate-y-0.5 hover:bg-blue-800 focus:outline-none focus-visible:ring-4 focus-visible:ring-blue-300 sm:bottom-5 sm:right-5"
        :aria-expanded="open.toString()"
        aria-controls="property-assistant-chat"
        aria-label="Open property assistant"
    >
        <i class="fa-solid" :class="open ? 'fa-xmark' : 'fa-wand-magic-sparkles'" aria-hidden="true"></i>
        <span x-text="open ? 'Close' : 'Help desk'"></span>
    </button>
</div>
