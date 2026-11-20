<x-guest-layout :title="__('Verify identity').' — '.config('app.name')">
    <div class="text-center mb-5">
        <h1 class="text-2xl font-bold text-slate-900">Verify your identity</h1>
        <p class="mt-2 text-sm text-slate-600">Enter your current authenticator code to continue. Super admins are asked to verify every 12 hours.</p>
    </div>
    <form method="post" action="{{ route('security.mfa.reauthenticate.verify') }}" data-turbo="false" class="space-y-4">
        @csrf
        <label for="code" class="block text-sm font-semibold text-slate-700">Authenticator or recovery code</label>
        <input id="code" name="code" required autofocus autocomplete="one-time-code" class="w-full rounded-xl border-slate-300 px-4 py-3 text-center text-lg tracking-widest" />
        <x-input-error :messages="$errors->get('code')" />
        <button class="w-full rounded-xl bg-emerald-700 px-4 py-3 font-semibold text-white">Continue</button>
    </form>
</x-guest-layout>
