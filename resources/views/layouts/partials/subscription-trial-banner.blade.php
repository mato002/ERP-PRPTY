@php($propertyTrialEndsAt = request()->attributes->get('property_trial_ends_at'))
@if ($propertyTrialEndsAt)
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-950" role="status">
        <span><strong>One-hour free trial</strong> · Time left: <time data-trial-countdown data-deadline="{{ $propertyTrialEndsAt->timestamp * 1000 }}" data-expired-url="{{ route('subscription.required') }}">calculating…</time>. Ends at {{ $propertyTrialEndsAt->format('M j, g:i A') }}. Choose a plan to keep your workspace after it ends.</span>
        <a class="shrink-0 font-semibold text-emerald-800 underline underline-offset-2" href="{{ route('subscription.required') }}">View plans</a>
    </div>
    <script>
        if (!window.__propertyTrialCountdown) {
            window.__propertyTrialCountdown = window.setInterval(() => {
                const clock = document.querySelector('[data-trial-countdown]');
                if (!clock) return;

                const remaining = Math.max(0, Math.ceil((Number(clock.dataset.deadline) - Date.now()) / 1000));
                const hours = Math.floor(remaining / 3600);
                const minutes = Math.floor((remaining % 3600) / 60);
                const seconds = remaining % 60;
                clock.textContent = `${hours}h ${minutes}m ${seconds}s`;

                if (remaining === 0) {
                    window.clearInterval(window.__propertyTrialCountdown);
                    window.location.assign(clock.dataset.expiredUrl);
                }
            }, 1000);
        }
    </script>
@endif
