<x-guest-layout :title="__('Two-step verification').' — '.config('app.name')">
    <div class="text-center mb-5">
        <h1 class="text-2xl font-bold text-slate-900">Two-step verification</h1>
        <p class="mt-2 text-sm text-slate-600">Enter the 6-digit code from your authenticator app, or a recovery code.</p>
    </div>
    <form method="post" action="{{ route('security.mfa.challenge.verify') }}" data-turbo="false" class="space-y-4">
        @csrf
        <label for="code" class="block text-sm font-semibold text-slate-700">Authenticator or recovery code</label>
        <input id="code" name="code" value="{{ old('code') }}" required autofocus autocomplete="one-time-code" inputmode="numeric" autocapitalize="off" spellcheck="false" class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-center font-mono text-xl font-semibold tracking-[0.35em] text-slate-950 caret-emerald-700 shadow-sm focus:border-emerald-600 focus:outline-none focus:ring-2 focus:ring-emerald-200" />
        <x-input-error :messages="$errors->get('code')" />
        <button id="verify-button" class="w-full rounded-xl bg-emerald-700 px-4 py-3 font-semibold text-white">Verify and sign in</button>
        <p id="verify-status" class="hidden text-center text-sm font-medium text-slate-600" role="status" aria-live="polite">Checking your code…</p>
    </form>
    <script>
        (() => {
            const input = document.getElementById('code');
            const form = input?.form;
            const button = document.getElementById('verify-button');
            const status = document.getElementById('verify-status');
            if (!input || !form || !button || !status) return;

            input.addEventListener('input', () => {
                if (!/^\d{6}$/.test(input.value.trim()) || form.dataset.submitting === 'true') return;
                form.dataset.submitting = 'true';
                button.disabled = true;
                button.textContent = 'Checking…';
                status.classList.remove('hidden');
                form.requestSubmit();
            });

            form.addEventListener('submit', () => {
                if (form.dataset.submitting === 'true') return;
                form.dataset.submitting = 'true';
                button.disabled = true;
                button.textContent = 'Checking…';
                status.classList.remove('hidden');
            });
        })();
    </script>
</x-guest-layout>
