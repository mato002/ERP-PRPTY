<x-property-layout>
    <x-slot name="header">SMS Settings</x-slot>

    <x-property.page
        title="SMS Provider"
        subtitle="Connect a company SMS account, manage its sender identity, and set delivery options."
    >
        @include('property.agent.settings.partials.subnav', ['active' => 'property.settings.sms'])

        <div class="mb-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-gray-800/80">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Current provider balance</h3>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $smsWallet['headline'] ?? 'Balance unavailable' }}</p>
                </div>
                @if ($canTopupSms)
                    <a href="#sms-topup-card" class="rounded-lg bg-teal-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-teal-800">Top up SMS wallet (STK Push)</a>
                @endif
            </div>
            @include('property.agent.communications.partials.sms_wallet_banner', ['compact' => false])
            @if ($canTopupSms)
                <div class="mt-4">@include('property.agent.communications.partials.sms_topup_card')</div>
            @endif
        </div>

        <form method="post" action="{{ route('property.settings.sms.store') }}" x-data="{ driver: @js(old('bulksms_driver', $effectiveDriver)) }" class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-5 shadow-sm space-y-4">
            @csrf

            <div class="rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/50 p-4">
                <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Current provider</h3>
                <p class="mt-1 text-xs text-slate-600 dark:text-slate-400">
                    @if ($usingDatabaseSetting)
                        Using database setting: <span class="font-semibold text-blue-600 dark:text-blue-400">{{ $effectiveDriverLabel }}</span>
                    @else
                        Using .env file setting: <span class="font-semibold text-blue-600 dark:text-blue-400">{{ $effectiveDriverLabel }}</span>
                    @endif
                </p>
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">SMS Provider</label>
                <select name="bulksms_driver" x-model="driver" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                    <option value="pradytec" @selected(old('bulksms_driver', $effectiveDriver) === 'pradytec')>Default SMS gateway</option>
                    <option value="africastalking" @selected(old('bulksms_driver', $effectiveDriver) === 'africastalking')>Africa's Talking</option>
                    <option value="twilio" @selected(old('bulksms_driver', $effectiveDriver) === 'twilio')>Twilio</option>
                    <option value="infobip" @selected(old('bulksms_driver', $effectiveDriver) === 'infobip')>Infobip</option>
                    <option value="vonage" @selected(old('bulksms_driver', $effectiveDriver) === 'vonage')>Vonage</option>
                    <option value="advanta" @selected(old('bulksms_driver', $effectiveDriver) === 'advanta')>Advanta</option>
                    <option value="celcom" @selected(old('bulksms_driver', $effectiveDriver) === 'celcom')>Celcom Africa</option>
                </select>
                @error('bulksms_driver')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Sender ID / alphanumeric name</label>
                <input name="bulksms_sender_id" value="{{ old('bulksms_sender_id', $senderId) }}" maxlength="100" required class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="Sender name or approved sending number" />
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Use the sender name or number approved by your provider. Twilio requires a number or Messaging Service SID.</p>
                @error('bulksms_sender_id')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>

            <section x-show="driver === 'africastalking'" x-cloak class="grid gap-4 rounded-xl border border-slate-200 p-4 dark:border-slate-700 sm:grid-cols-2">
                <h3 class="sm:col-span-2 text-sm font-semibold text-slate-900 dark:text-white">Africa’s Talking account</h3>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Username</label>
                    <input name="bulksms_africastalking_username" value="{{ old('bulksms_africastalking_username', $africaTalkingUsername ?? '') }}" autocomplete="off" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                    @error('bulksms_africastalking_username')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">API key</label>
                    <input type="password" name="bulksms_africastalking_api_key" autocomplete="new-password" placeholder="{{ $hasAfricaTalkKey ? 'Saved - leave blank to keep' : 'Enter API key' }}" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                    @error('bulksms_africastalking_api_key')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
            </section>

            <section x-show="driver === 'twilio'" x-cloak class="grid gap-4 rounded-xl border border-slate-200 p-4 dark:border-slate-700 sm:grid-cols-2">
                <h3 class="sm:col-span-2 text-sm font-semibold text-slate-900 dark:text-white">Twilio account</h3>
                <div><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Account SID</label><input name="sms_twilio_account_sid" value="{{ old('sms_twilio_account_sid', $providerCredentials['twilio_account_sid'] ?? '') }}" autocomplete="off" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />@error('sms_twilio_account_sid')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
                <div><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Auth token</label><input type="password" name="sms_twilio_auth_token" autocomplete="new-password" placeholder="{{ filled($providerCredentials['twilio_auth_token'] ?? null) ? 'Saved - leave blank to keep' : 'Enter auth token' }}" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />@error('sms_twilio_auth_token')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
            </section>

            <section x-show="driver === 'infobip'" x-cloak class="grid gap-4 rounded-xl border border-slate-200 p-4 dark:border-slate-700 sm:grid-cols-2">
                <h3 class="sm:col-span-2 text-sm font-semibold text-slate-900 dark:text-white">Infobip account</h3>
                <div><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Base URL</label><input type="url" name="sms_infobip_base_url" value="{{ old('sms_infobip_base_url', $providerCredentials['infobip_base_url'] ?? '') }}" placeholder="https://xxxxx.api.infobip.com" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />@error('sms_infobip_base_url')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
                <div><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">API key</label><input type="password" name="sms_infobip_api_key" autocomplete="new-password" placeholder="{{ filled($providerCredentials['infobip_api_key'] ?? null) ? 'Saved - leave blank to keep' : 'Enter API key' }}" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />@error('sms_infobip_api_key')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
            </section>

            <section x-show="driver === 'vonage'" x-cloak class="grid gap-4 rounded-xl border border-slate-200 p-4 dark:border-slate-700 sm:grid-cols-2">
                <h3 class="sm:col-span-2 text-sm font-semibold text-slate-900 dark:text-white">Vonage account</h3>
                <div><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">API key</label><input name="sms_vonage_api_key" value="{{ old('sms_vonage_api_key', $providerCredentials['vonage_api_key'] ?? '') }}" autocomplete="off" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />@error('sms_vonage_api_key')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
                <div><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">API secret</label><input type="password" name="sms_vonage_api_secret" autocomplete="new-password" placeholder="{{ filled($providerCredentials['vonage_api_secret'] ?? null) ? 'Saved - leave blank to keep' : 'Enter API secret' }}" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />@error('sms_vonage_api_secret')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
            </section>

            <section x-show="driver === 'advanta'" x-cloak class="grid gap-4 rounded-xl border border-slate-200 p-4 dark:border-slate-700 sm:grid-cols-2">
                <h3 class="sm:col-span-2 text-sm font-semibold text-slate-900 dark:text-white">Advanta account</h3>
                <div><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Partner ID</label><input name="sms_advanta_partner_id" value="{{ $providerCredentials['advanta_partner_id'] ?? '' }}" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" /></div>
                <div><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">API key</label><input type="password" name="sms_advanta_api_key" autocomplete="new-password" placeholder="{{ filled($providerCredentials['advanta_api_key'] ?? null) ? 'Saved — leave blank to keep' : 'Enter API key' }}" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" /></div>
            </section>
            <section x-show="driver === 'celcom'" x-cloak class="grid gap-4 rounded-xl border border-slate-200 p-4 dark:border-slate-700 sm:grid-cols-2">
                <h3 class="sm:col-span-2 text-sm font-semibold text-slate-900 dark:text-white">Celcom Africa account</h3>
                <div><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Partner ID</label><input name="sms_celcom_partner_id" value="{{ $providerCredentials['celcom_partner_id'] ?? '' }}" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" /></div>
                <div><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">API key</label><input type="password" name="sms_celcom_api_key" autocomplete="new-password" placeholder="{{ filled($providerCredentials['celcom_api_key'] ?? null) ? 'Saved — leave blank to keep' : 'Enter API key' }}" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" /></div>
            </section>

            <section class="grid gap-4 rounded-xl border border-slate-200 p-4 dark:border-slate-700 sm:grid-cols-2">
                <h3 class="sm:col-span-2 text-sm font-semibold text-slate-900 dark:text-white">WhatsApp Cloud API (this agency)</h3>
                <div><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Permanent access token</label><input type="password" name="whatsapp_cloud_api_token" autocomplete="new-password" placeholder="{{ filled($whatsappCredentials['cloud_api_token'] ?? null) ? 'Saved — leave blank to keep' : 'Optional Meta token' }}" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" /></div>
                <div><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Phone number ID</label><input name="whatsapp_phone_number_id" value="{{ old('whatsapp_phone_number_id', $whatsappCredentials['phone_number_id'] ?? '') }}" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" /></div>
                <div><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Graph API version</label><input name="whatsapp_graph_api_version" value="{{ old('whatsapp_graph_api_version', $whatsappCredentials['graph_api_version'] ?? config('services.whatsapp.graph_api_version')) }}" placeholder="v21.0" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" /></div>
                <p class="sm:col-span-2 text-xs text-slate-500">Workspace credentials are encrypted. The shared Meta webhook still uses the platform app secret and verify token. WhatsApp free-form replies require an open 24-hour customer service window.</p>
            </section>

            <section class="grid gap-4 rounded-xl border border-slate-200 p-4 dark:border-slate-700 sm:grid-cols-2">
                <h3 class="sm:col-span-2 text-sm font-semibold text-slate-900 dark:text-white">Delivery and balance alerts</h3>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Delivery report webhook secret</label>
                    <input type="password" name="bulksms_webhook_secret" autocomplete="new-password" placeholder="{{ $hasWebhookSecret ? 'Saved — leave blank to keep' : 'Optional shared secret' }}" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                    <p class="mt-1 text-xs text-slate-500">Webhook URL: <code>{{ $smsDeliveryWebhookUrl }}</code>. Configure your provider to send the secret in the <code>X-Delivery-Report-Secret</code> header.</p>
                    @error('bulksms_webhook_secret')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Low balance alert ({{ $workspaceCurrency }})</label>
                    <input type="number" name="sms_low_balance_threshold_amount" min="0" max="10000000" step="1" value="{{ old('sms_low_balance_threshold_amount', $lowBalanceAmount) }}" required class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                    <p class="mt-1 text-xs text-slate-500">A system alert appears when the balance falls below this amount.</p>
                    @error('sms_low_balance_threshold_amount')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <label class="inline-flex items-start gap-2 text-sm text-slate-700 dark:text-slate-200">
                    <input type="checkbox" name="sms_log_delivery_reports" value="1" @checked(old('sms_log_delivery_reports', $logDeliveryReports)) class="mt-1 rounded border-slate-300" />
                    <span>Log delivery reports (DLR)</span>
                </label>
                <label class="inline-flex items-start gap-2 text-sm text-slate-700 dark:text-slate-200">
                    <input type="checkbox" name="sms_fallback_email_on_failure" value="1" @checked(old('sms_fallback_email_on_failure', $fallbackEmailOnSmsFailure)) class="mt-1 rounded border-slate-300" />
                    <span>Send invoice by email if SMS delivery fails</span>
                </label>
                @error('sms_log_delivery_reports')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                @error('sms_fallback_email_on_failure')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
            </section>

            <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">Save SMS settings</button>
        </form>
        <form method="post" action="{{ route('property.settings.sms.test') }}" class="mt-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-gray-800/80">
            @csrf
            <h2 class="font-semibold text-slate-900 dark:text-white">Send a test SMS</h2>
            <p class="mt-1 text-xs text-slate-500">Sends a real SMS and deducts it from this agency’s wallet/provider balance.</p>
            <div class="mt-3 flex gap-2"><input name="test_phone" value="{{ old('test_phone') }}" placeholder="0712345678" required class="min-w-0 flex-1 rounded-lg border px-3 py-2 dark:bg-gray-900"><button class="rounded-lg border px-4 py-2 text-sm">Send test</button></div>
            @error('test_phone')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </form>

        <div class="mt-6">
            <a href="{{ route('property.settings.index') }}" class="text-sm font-medium text-blue-600 dark:text-blue-400 hover:underline">← Back to settings</a>
        </div>
    </x-property.page>
</x-property-layout>
