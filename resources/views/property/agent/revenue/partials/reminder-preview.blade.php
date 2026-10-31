<div data-arrears-reminder-preview data-url="{{ route('property.revenue.arrears.reminder_preview', absolute: false) }}" class="mt-3 w-full rounded-xl border border-sky-200 bg-sky-50/70 p-3 text-left dark:border-sky-900 dark:bg-sky-950/20" aria-live="polite">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-xs font-bold uppercase tracking-wide text-slate-800 dark:text-slate-100">Message preview</h3>
        <span class="text-[11px] text-slate-500 dark:text-slate-400" data-preview-note>Loading sample…</span>
    </div>
    <div class="mt-2 space-y-2" data-preview-messages>
        <p class="text-xs text-slate-600 dark:text-slate-300" data-preview-loading>Loading the selected reminder preview…</p>
    </div>
</div>
<script>
    (() => {
        const preview = document.currentScript?.previousElementSibling;
        const form = preview?.closest('form');
        if (!preview || !form || form.dataset.previewBound === '1') return;
        form.dataset.previewBound = '1';
        const template = form.querySelector('[name="template_key"]');
        const channel = form.querySelector('[name="channel"]');
        const note = preview.querySelector('[data-preview-note]');
        const output = preview.querySelector('[data-preview-messages]');
        let controller;

        const addMessage = (label, body, subject = '') => {
            const card = document.createElement('section');
            card.className = 'rounded-lg border border-sky-100 bg-white p-3 dark:border-slate-700 dark:bg-slate-900';
            const heading = document.createElement('p');
            heading.className = 'mb-1 text-[11px] font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400';
            heading.textContent = label;
            card.appendChild(heading);
            if (subject) {
                const subjectLine = document.createElement('p');
                subjectLine.className = 'mb-1 text-xs font-semibold text-slate-800 dark:text-slate-100';
                subjectLine.textContent = `Subject: ${subject}`;
                card.appendChild(subjectLine);
            }
            const text = document.createElement('p');
            text.className = 'whitespace-pre-wrap break-words text-xs leading-relaxed text-slate-700 dark:text-slate-200';
            text.textContent = body;
            card.appendChild(text);
            output.appendChild(card);
        };

        const loadPreview = async () => {
            if (!template || !channel || !output) return;
            controller?.abort();
            controller = new AbortController();
            note.textContent = 'Updating preview…';
            output.replaceChildren();
            try {
                const url = new URL(preview.dataset.url, window.location.origin);
                url.searchParams.set('template_key', template.value);
                url.searchParams.set('channel', channel.value);
                const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: controller.signal });
                if (!response.ok) throw new Error('Preview unavailable');
                const result = await response.json();
                note.textContent = result.sample_note || 'Sample message';
                Object.entries(result.messages || {}).forEach(([key, value]) => {
                    if (key === 'sms') addMessage('SMS', value);
                    if (key === 'email') addMessage('Email', value.body || '', value.subject || '');
                });
                if (!output.childElementCount) {
                    const empty = document.createElement('p');
                    empty.className = 'text-xs text-slate-600 dark:text-slate-300';
                    empty.textContent = 'No preview is available for this channel.';
                    output.appendChild(empty);
                }
            } catch (error) {
                if (error.name === 'AbortError') return;
                note.textContent = 'Preview unavailable';
                output.replaceChildren();
                const message = document.createElement('p');
                message.className = 'text-xs text-rose-700 dark:text-rose-300';
                message.textContent = 'Could not load the message preview. Please try changing the template or channel again.';
                output.appendChild(message);
            }
        };

        template?.addEventListener('change', loadPreview);
        channel?.addEventListener('change', loadPreview);
        loadPreview();
    })();
</script>
