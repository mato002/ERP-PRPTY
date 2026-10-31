<x-guest-layout :title="__('Authenticator security').' — '.config('app.name')">
    <div class="mb-5">
        <h1 class="text-2xl font-bold text-slate-900">Authenticator security</h1>
        <p class="mt-2 text-sm text-slate-600">Use an authenticator app such as Microsoft Authenticator, Google Authenticator, or 1Password.</p>
    </div>

    @if ($enabled)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900">
            Authenticator MFA is enabled{{ $user->mfa_enabled_at ? ' since '.$user->mfa_enabled_at->format('M j, Y') : '' }}.
            @if ($user->is_super_admin)
                Super administrator MFA is mandatory.
            @else
                <form method="post" action="{{ route('security.mfa.disable') }}" class="mt-4 space-y-3">
                    @csrf @method('delete')
                    <input type="password" name="current_password" required autocomplete="current-password" placeholder="Current password" class="w-full rounded-lg border-slate-300 px-3 py-2 text-slate-900" />
                    <input name="code" required inputmode="numeric" pattern="[0-9]{6}" placeholder="Current 6-digit authenticator code" class="w-full rounded-lg border-slate-300 px-3 py-2 text-slate-900" />
                    <button class="rounded-lg bg-rose-700 px-4 py-2 font-semibold text-white">Disable MFA</button>
                </form>
            @endif
            <a href="{{ route('security.mfa.recovery') }}" class="mt-4 inline-block font-semibold underline">View or regenerate recovery codes</a>
        </div>
    @else
        <ol class="mb-5 list-decimal space-y-2 pl-5 text-sm text-slate-700">
            <li>Scan the QR code with your authenticator app, or enter the setup key below.</li>
            <li>Enter the current 6-digit code to confirm setup.</li>
            <li>Save the recovery codes somewhere private.</li>
        </ol>
        @if ($provisioningQrCode)
            <div class="mb-5 flex flex-col items-center rounded-xl border border-slate-200 bg-white p-4 text-center">
                <img src="{{ $provisioningQrCode }}" alt="Authenticator setup QR code" width="220" height="220" class="h-56 w-56 max-w-full" />
                <p class="mt-2 text-xs text-slate-500">Scan this code from your authenticator app’s add-account screen.</p>
            </div>
        @endif
        <div class="mb-5 break-all rounded-xl border border-slate-200 bg-slate-50 p-4">
            <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Setup key</p>
            <code class="mt-2 block text-lg font-bold tracking-wider text-slate-900">{{ $secret }}</code>
            <p class="mt-3 text-xs text-slate-500">If your authenticator supports an otpauth URI, use:</p>
            <code class="mt-1 block text-xs text-slate-700">{{ $provisioningUri }}</code>
        </div>
        <form method="post" action="{{ route('security.mfa.enable') }}" class="space-y-4">
            @csrf
            <input type="password" name="current_password" required autocomplete="current-password" placeholder="Current password" class="w-full rounded-xl border-slate-300 px-4 py-3" />
            <input name="code" required inputmode="numeric" pattern="[0-9]{6}" autocomplete="one-time-code" placeholder="6-digit authenticator code" class="w-full rounded-xl border-slate-300 px-4 py-3 text-center text-lg tracking-widest" />
            <x-input-error :messages="$errors->all()" />
            <button class="w-full rounded-xl bg-emerald-700 px-4 py-3 font-semibold text-white">Enable authenticator MFA</button>
        </form>
    @endif

    @if (! $user->is_super_admin)
        <p class="mt-5 text-center text-sm"><a href="{{ route('profile.edit') }}" data-turbo-frame="_top" class="font-semibold text-emerald-800 underline">Back to profile</a></p>
    @endif
</x-guest-layout>
