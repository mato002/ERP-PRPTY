<x-guest-layout :title="__('MFA recovery codes').' — '.config('app.name')">
    <h1 class="text-2xl font-bold text-slate-900">Recovery codes</h1>
    <p class="mt-2 text-sm text-slate-600">Each code can be used once. Store these offline; they are shown only when created.</p>
    @if (count($codes))
        <div class="my-5 grid grid-cols-2 gap-2 rounded-xl border border-amber-200 bg-amber-50 p-4 font-mono text-sm">
            @foreach ($codes as $code)<code>{{ $code }}</code>@endforeach
        </div>
        <p class="text-sm text-slate-600">MFA is enabled and you are signed in. Save these recovery codes, then continue to your workspace.</p>
    @else
        <p class="my-5 rounded-lg bg-slate-100 p-4 text-sm text-slate-700">Recovery codes are not displayed again after leaving this page. Regenerate them below if needed.</p>
    @endif
    <form method="post" action="{{ route('security.mfa.finish-setup') }}" class="mt-5">
        @csrf
        <button class="w-full rounded-xl bg-emerald-700 px-4 py-3 font-semibold text-white">Continue to workspace</button>
    </form>
    <form method="post" action="{{ route('security.mfa.recovery.regenerate') }}" class="space-y-3">
        @csrf
        <input type="password" name="current_password" required autocomplete="current-password" placeholder="Current password" class="w-full rounded-xl border-slate-300 px-4 py-3" />
        <input name="code" required inputmode="numeric" pattern="[0-9]{6}" placeholder="Current 6-digit authenticator code" class="w-full rounded-xl border-slate-300 px-4 py-3" />
        <x-input-error :messages="$errors->all()" />
        <button class="w-full rounded-xl bg-slate-900 px-4 py-3 font-semibold text-white">Generate new recovery codes</button>
    </form>
    <p class="mt-5 text-center text-sm"><a href="{{ route('security.mfa.setup') }}" class="font-semibold text-emerald-800 underline">Back to security settings</a></p>
</x-guest-layout>
