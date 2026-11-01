<x-guest-layout :title="__('Two-step verification').' — '.config('app.name')">
    <div class="text-center mb-5">
        <h1 class="text-2xl font-bold text-slate-900">Two-step verification</h1>
        <p class="mt-2 text-sm text-slate-600">Enter the 6-digit code from your authenticator app, or a recovery code.</p>
    </div>
    <form method="post" action="{{ route('security.mfa.challenge.verify') }}" data-turbo="false" class="space-y-4">
        @csrf
        <label for="code" class="block text-sm font-semibold text-slate-700">Authenticator or recovery code</label>
        <input id="code" name="code" value="{{ old('code') }}" required autofocus autocomplete="one-time-code" class="w-full rounded-xl border-slate-300 px-4 py-3 text-center text-lg tracking-widest" />
        <x-input-error :messages="$errors->get('code')" />
        <button class="w-full rounded-xl bg-emerald-700 px-4 py-3 font-semibold text-white">Verify and sign in</button>
    </form>
</x-guest-layout>
