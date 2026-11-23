<x-property-layout>
    <x-slot name="header">Email Gateway</x-slot>
    <x-property.page title="Agency Email Gateway" subtitle="Configure SMTP delivery for this agency workspace. Leave the password blank to keep the saved credential.">
        @include('property.agent.settings.partials.subnav', ['active' => 'property.settings.email'])
        <form method="post" action="{{ route('property.settings.email.store') }}" class="max-w-3xl space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-gray-800/80">
            @csrf
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach (['host' => 'SMTP host', 'port' => 'Port', 'username' => 'Username', 'from_address' => 'From email', 'from_name' => 'Sender name'] as $field => $label)
                    <label class="text-sm">{{ $label }}<input name="{{ $field }}" value="{{ old($field, $settings[$field] ?? '') }}" @if($field === 'port') type="number" min="1" max="65535" required @endif class="mt-1 w-full rounded-lg border px-3 py-2 dark:bg-gray-900" />@error($field)<span class="text-xs text-red-600">{{ $message }}</span>@enderror</label>
                @endforeach
                <label class="text-sm">Transport security<select name="encryption" class="mt-1 w-full rounded-lg border px-3 py-2 dark:bg-gray-900"><option value="tls" @selected(old('encryption', $settings['encryption']) === 'tls')>TLS</option><option value="ssl" @selected(old('encryption', $settings['encryption']) === 'ssl')>SSL</option><option value="none" @selected(old('encryption', $settings['encryption']) === 'none')>None</option></select></label>
                <label class="text-sm">SMTP password<input name="password" type="password" autocomplete="new-password" placeholder="{{ $settings['has_password'] ? 'Saved — leave blank to keep' : 'Enter SMTP password' }}" class="mt-1 w-full rounded-lg border px-3 py-2 dark:bg-gray-900" />@error('password')<span class="text-xs text-red-600">{{ $message }}</span>@enderror</label>
            </div>
            <button class="rounded-lg bg-teal-700 px-4 py-2 text-sm font-semibold text-white">Save email settings</button>
        </form>
        <form method="post" action="{{ route('property.settings.email.test') }}" class="mt-4 max-w-3xl rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-gray-800/80">
            @csrf
            <h2 class="font-semibold">Test delivery</h2><p class="mt-1 text-xs text-slate-500">Sends one real email using the saved agency gateway.</p>
            <div class="mt-3 flex gap-2"><input type="email" required name="test_email" value="{{ old('test_email') }}" placeholder="you@example.co.ke" class="min-w-0 flex-1 rounded-lg border px-3 py-2 dark:bg-gray-900"><button class="rounded-lg border px-4 py-2 text-sm">Send test</button></div>
            @error('test_email')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
        </form>
    </x-property.page>
</x-property-layout>
