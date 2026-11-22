<?php

namespace App\Services;

use App\Models\SmsLog;
use App\Models\PropertyPortalSetting;
use App\Services\Property\SmsDeliveryErrorPresenter;
use App\Models\SmsSchedule;
use App\Models\SmsWallet;
use App\Models\SmsWalletTopup;
use App\Models\SmsWalletTransaction;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class BulkSmsService
{
    private ?array $baseBulksmsConfig = null;

    private ?int $smsWorkspaceUserId = null;

    private function presentErrorForAgent(string $error): string
    {
        return app(SmsDeliveryErrorPresenter::class)->forAgent($error);
    }

    /** Active SMS gateway for the current company workspace. */
    public function smsDriver(): string
    {
        $this->applyPortalProviderSettings($this->smsWorkspaceUserId);
        $dbDriver = config('bulksms.workspace_driver')
            ?: PropertyPortalSetting::getGlobalValue('bulksms_driver');
        if ($dbDriver !== null && trim($dbDriver) !== '') {
            $driver = strtolower(trim($dbDriver));
        } else {
            $driver = strtolower(trim((string) config('bulksms.driver', 'pradytec')));
        }

        return in_array($driver, ['pradytec', 'africastalking', 'twilio', 'infobip', 'vonage', 'advanta', 'celcom'], true) ? $driver : 'pradytec';
    }

    private function applyPortalProviderSettings(?int $userId = null): void
    {
        $this->baseBulksmsConfig ??= (array) config('bulksms', []);
        config(['bulksms' => $this->baseBulksmsConfig]);

        $ownerId = $this->workspaceOwnerId($userId);
        $this->smsWorkspaceUserId = $ownerId;
        $workspaceCredentials = [];
        if ($ownerId) {
            $encrypted = PropertyPortalSetting::getWorkspaceValue('sms_provider_credentials', null, $ownerId);
            if ($encrypted) {
                try {
                    $workspaceCredentials = (array) json_decode(decrypt($encrypted), true, flags: JSON_THROW_ON_ERROR);
                } catch (Throwable) {
                    $workspaceCredentials = [];
                }
            }
            config(['bulksms.workspace_driver' => PropertyPortalSetting::getWorkspaceValue('bulksms_driver', null, $ownerId)]);
        }

        $senderId = trim((string) ($workspaceCredentials['sender_id'] ?? ''));
        if ($senderId === '') {
            $senderId = trim((string) PropertyPortalSetting::getGlobalValue('bulksms_sender_id', ''));
        }
        if ($senderId === '') {
            $senderId = trim((string) config('bulksms.provider.sender_id', ''));
        }
        if ($senderId !== '') {
            config([
                'bulksms.provider.sender_id' => $senderId,
                'bulksms.africastalking.sender_id' => $senderId,
            ]);
        }

        foreach ([
            'username' => 'africastalking_username',
            'api_key' => 'africastalking_api_key',
        ] as $configKey => $credentialKey) {
            $value = $workspaceCredentials[$credentialKey] ?? null;
            if (! filled($value) && $configKey === 'username') {
                $value = PropertyPortalSetting::getGlobalValue('bulksms_africastalking_username');
            }
            if (! filled($value) && $configKey === 'api_key') {
                $value = $this->decryptPortalSecret('bulksms_africastalking_api_key');
            }
            if (filled($value)) config(['bulksms.africastalking.'.$configKey => $value]);
        }
        if (filled($workspaceCredentials['twilio_account_sid'] ?? null)) {
            config(['bulksms.twilio.account_sid' => $workspaceCredentials['twilio_account_sid']]);
        }
        if (filled($workspaceCredentials['twilio_auth_token'] ?? null)) {
            config(['bulksms.twilio.auth_token' => $workspaceCredentials['twilio_auth_token']]);
        }
        if (filled($workspaceCredentials['infobip_base_url'] ?? null)) {
            config(['bulksms.infobip.base_url' => $workspaceCredentials['infobip_base_url']]);
        }
        if (filled($workspaceCredentials['infobip_api_key'] ?? null)) {
            config(['bulksms.infobip.api_key' => $workspaceCredentials['infobip_api_key']]);
        }
        if (filled($workspaceCredentials['vonage_api_key'] ?? null)) {
            config(['bulksms.vonage.api_key' => $workspaceCredentials['vonage_api_key']]);
        }
        if (filled($workspaceCredentials['vonage_api_secret'] ?? null)) {
            config(['bulksms.vonage.api_secret' => $workspaceCredentials['vonage_api_secret']]);
        }
        foreach (['advanta', 'celcom'] as $gateway) {
            foreach (['partner_id', 'api_key'] as $credential) {
                if (filled($workspaceCredentials[$gateway.'_'.$credential] ?? null)) {
                    config(['bulksms.'.$gateway.'.'.$credential => $workspaceCredentials[$gateway.'_'.$credential]]);
                }
            }
        }

        // Delivery webhooks are currently shared Pradytec callbacks. Keep this
        // secret global until callbacks can be routed to a workspace/provider.
        $webhookSecret = $this->decryptPortalSecret('bulksms_webhook_secret');
        if ($webhookSecret !== '') {
            config(['bulksms.webhook_secret' => $webhookSecret]);
        }
    }

    private function workspaceOwnerId(?int $userId = null): ?int
    {
        $user = Auth::user();
        if ($user && $user->property_portal_role === 'agent') {
            return (int) $user->subscriptionOwnerId();
        }
        if ($userId) {
            $actor = \App\Models\User::query()->find($userId);
            if ($actor && $actor->property_portal_role === 'agent') {
                return (int) $actor->subscriptionOwnerId();
            }
            if ($actor) {
                $ownerIds = \App\Models\Concerns\AgentWorkspaceScope::workspaceOwnerIds();
                if ($ownerIds !== []) return (int) $ownerIds[0];
            }
        }

        $ownerIds = \App\Models\Concerns\AgentWorkspaceScope::workspaceOwnerIds();

        return $ownerIds !== [] ? (int) $ownerIds[0] : null;
    }

    private function decryptPortalSecret(string $key, ?int $ownerId = null): string
    {
        $value = trim((string) ($ownerId
            ? PropertyPortalSetting::getWorkspaceValue($key, '', $ownerId)
            : PropertyPortalSetting::getGlobalValue($key, '')));
        if ($value === '') {
            return '';
        }

        try {
            return decrypt($value);
        } catch (Throwable) {
            return $value;
        }
    }

    private function isAfricasTalkingDriver(): bool
    {
        return $this->smsDriver() === 'africastalking';
    }

    private function providerConfigured(): bool
    {
        if (in_array($this->smsDriver(), ['twilio', 'infobip', 'vonage'], true)) {
            return match ($this->smsDriver()) {
                'twilio' => filled(config('bulksms.twilio.account_sid')) && filled(config('bulksms.twilio.auth_token')) && filled(config('bulksms.provider.sender_id')),
                'infobip' => filled(config('bulksms.infobip.base_url')) && filled(config('bulksms.infobip.api_key')) && filled(config('bulksms.provider.sender_id')),
                'vonage' => filled(config('bulksms.vonage.api_key')) && filled(config('bulksms.vonage.api_secret')) && filled(config('bulksms.provider.sender_id')),
            };
        }
        if (in_array($this->smsDriver(), ['advanta', 'celcom'], true)) {
            $cfg = (array) config('bulksms.'.$this->smsDriver(), []);
            return filled($cfg['partner_id'] ?? null) && filled($cfg['api_key'] ?? null) && filled(config('bulksms.provider.sender_id'));
        }
        if ($this->isAfricasTalkingDriver()) {
            return $this->africastalkingConfigured();
        }

        $cfg = (array) config('bulksms.provider', []);
        $apiUrl = rtrim((string) ($cfg['api_url'] ?? ''), '/');
        $clientId = trim((string) ($cfg['client_id'] ?? ''));
        $apiKey = trim((string) ($cfg['api_key'] ?? ''));

        return $apiUrl !== '' && $clientId !== '' && $apiKey !== '';
    }

    private function africastalkingConfigured(): bool
    {
        $cfg = (array) config('bulksms.africastalking', []);
        $username = trim((string) ($cfg['username'] ?? ''));
        $apiKey = trim((string) ($cfg['api_key'] ?? ''));
        $senderId = trim((string) ($cfg['sender_id'] ?? ''));

        return $username !== '' && $apiKey !== '' && $senderId !== '';
    }

    private function localWalletBalanceValue(): float
    {
        if (! Schema::hasTable('sms_wallets')) {
            return 0.0;
        }

        if ($this->smsWorkspaceUserId === null) {
            $this->smsWorkspaceUserId = $this->workspaceOwnerId(Auth::id());
        }

        return (float) SmsWallet::forWorkspace($this->smsWorkspaceUserId)->balance;
    }

    public function providerLabel(): string
    {
        return match ($this->smsDriver()) {
            'africastalking' => "Africa's Talking",
            'twilio' => 'Twilio',
            'infobip' => 'Infobip',
            'vonage' => 'Vonage',
            'advanta' => 'Advanta',
            'celcom' => 'Celcom Africa',
            default => 'Default SMS gateway',
        };
    }

    private function billingMode(): string
    {
        $mode = strtolower((string) config('bulksms.billing_mode', 'local_wallet'));

        // Every agency send consumes its workspace credit, including when the
        // upstream gateway is billed directly. This prevents a shared platform
        // gateway account from becoming an unmetered agency balance.
        if (in_array($this->smsDriver(), ['africastalking', 'twilio', 'infobip', 'vonage', 'advanta', 'celcom'], true)) {
            return 'both';
        }

        return in_array($mode, ['local_wallet', 'provider', 'both'], true) ? $mode : 'local_wallet';
    }

    /**
     * Provider balance in currency units (e.g. KES), when supported.
     *
     * @return array{ok:bool,balance?:float,units?:float,price_per_unit?:float,error?:string,cached?:bool}
     */
    public function providerBalance(): array
    {
        if ($this->isAfricasTalkingDriver()) {
            return $this->africastalkingBalance();
        }
        if (in_array($this->smsDriver(), ['twilio', 'infobip', 'vonage', 'advanta', 'celcom'], true)) {
            return ['ok' => false, 'error' => $this->providerLabel().' balance is managed in the provider account.'];
        }

        $cfg = (array) config('bulksms.provider', []);
        $apiUrl = rtrim((string) ($cfg['api_url'] ?? ''), '/');
        $clientId = trim((string) ($cfg['client_id'] ?? ''));
        $apiKey = trim((string) ($cfg['api_key'] ?? ''));
        $balancePath = ltrim((string) ($cfg['balance_path'] ?? ''), '/');

        if ($apiUrl === '' || $clientId === '' || $apiKey === '') {
            return ['ok' => false, 'error' => 'Bulk SMS provider is not configured (missing api_url/client_id/api_key).'];
        }
        if ($balancePath === '') {
            return ['ok' => false, 'error' => 'Provider balance endpoint is not configured. Set BULKSMS_BALANCE_PATH.'];
        }

        try {
            $verify = (bool) ($cfg['verify_ssl'] ?? true);
            $response = Http::timeout((int) ($cfg['timeout_seconds'] ?? 20))
                ->withOptions(['verify' => $verify])
                ->withHeaders([
                    'X-API-KEY' => $apiKey,
                    'Accept' => 'application/json',
                ])
                ->get($apiUrl.'/'.$clientId.'/'.$balancePath);

            $json = $response->json();
            if (! $response->ok() || ! is_array($json)) {
                if ($response->status() === 429) {
                    return $this->providerBalanceFromCacheOrError('Provider rate limit (429). Showing last known balance.');
                }

                // If SSL verify was true and provider failed due to CA issue, attempt one retry with verify=false
                $body = $response->body();
                if ($verify && str_contains((string) $body, 'cURL error 60')) {
                    $response = Http::timeout((int) ($cfg['timeout_seconds'] ?? 20))
                        ->withOptions(['verify' => false])
                        ->withHeaders([
                            'X-API-KEY' => $apiKey,
                            'Accept' => 'application/json',
                        ])
                        ->get($apiUrl.'/'.$clientId.'/'.$balancePath);
                    $json = $response->json();
                    if (! $response->ok() || ! is_array($json)) {
                        return ['ok' => false, 'error' => $this->presentErrorForAgent('Provider balance error: '.$response->status().' '.$response->body())];
                    }
                } else {
                    return ['ok' => false, 'error' => $this->presentErrorForAgent('Provider balance error: '.$response->status().' '.$response->body())];
                }
            }

            $parsed = $this->parseProviderBalanceResponse($json);
            if ($parsed['balance'] === null) {
                return ['ok' => false, 'error' => 'Provider balance response did not include a balance field.'];
            }

            $display = $this->applyProviderBalanceApiResponse($parsed);

            return $this->providerBalanceResultFromParsed($display);
        } catch (Throwable $e) {
            // If SSL verify was true and we hit cURL error 60, retry once with verify=false
            if (str_contains($e->getMessage(), 'cURL error 60')) {
                try {
                    $response = Http::timeout((int) ($cfg['timeout_seconds'] ?? 20))
                        ->withOptions(['verify' => false])
                        ->withHeaders([
                            'X-API-KEY' => $apiKey,
                            'Accept' => 'application/json',
                        ])
                        ->get($apiUrl.'/'.$clientId.'/'.$balancePath);
                    $json = $response->json();
                    if (! $response->ok() || ! is_array($json)) {
                        return ['ok' => false, 'error' => $this->presentErrorForAgent('Provider balance error: '.$response->status().' '.$response->body())];
                    }
                    $parsed = $this->parseProviderBalanceResponse($json);
                    if ($parsed['balance'] === null) {
                        return ['ok' => false, 'error' => 'Provider balance response did not include a balance field.'];
                    }

                    $display = $this->applyProviderBalanceApiResponse($parsed);

                    return $this->providerBalanceResultFromParsed($display);
                } catch (Throwable $e2) {
                    return $this->providerBalanceFromCacheOrError('Provider balance connection failed: '.$e2->getMessage());
                }
            }

            return $this->providerBalanceFromCacheOrError('Provider balance connection failed: '.$e->getMessage());
        }
    }

    public function rememberProviderBalance(
        float $balance,
        ?string $source = null,
        ?float $units = null,
        ?float $pricePerUnit = null,
        ?float $apiBalance = null,
        ?float $pendingDebit = null
    ): void {
        $api = $apiBalance ?? $balance;
        $pending = max(0, round($pendingDebit ?? 0, 4));

        Cache::put($this->providerBalanceCacheKey(), [
            'balance' => round($balance, 4),
            'api_balance' => round($api, 4),
            'pending_debit' => $pending,
            'units' => $units !== null ? round($units, 4) : null,
            'price_per_unit' => $pricePerUnit !== null ? round($pricePerUnit, 4) : null,
            'updated_at' => now()->toIso8601String(),
            'source' => $source,
        ], now()->addHours(24));
    }

    public function clearProviderBalanceCache(): void
    {
        Cache::forget($this->providerBalanceCacheKey());
    }

    /**
     * Track spend locally when the provider balance API has not caught up yet.
     */
    public function debitCachedProviderBalance(float $amount): void
    {
        if ($amount <= 0) {
            return;
        }

        $entry = Cache::get($this->providerBalanceCacheKey());
        if (! is_array($entry) || ! isset($entry['balance'])) {
            return;
        }

        $apiBalance = (float) ($entry['api_balance'] ?? $entry['balance']);
        $pending = round((float) ($entry['pending_debit'] ?? 0) + $amount, 4);
        $display = max(0, round($apiBalance - $pending, 4));
        $price = isset($entry['price_per_unit']) && (float) $entry['price_per_unit'] > 0
            ? (float) $entry['price_per_unit']
            : $this->configuredCostFallback();
        $units = $price > 0 ? round($display / $price, 4) : ($entry['units'] ?? null);

        $this->rememberProviderBalance(
            $display,
            'send_debit',
            is_numeric($units) ? (float) $units : null,
            $price,
            $apiBalance,
            $pending
        );
    }

    /**
     * @param  array{balance: ?float, units: ?float, price_per_unit: ?float}  $parsed
     * @return array{balance: float, units: ?float, price_per_unit: ?float}
     */
    private function applyProviderBalanceApiResponse(array $parsed): array
    {
        $newApi = (float) $parsed['balance'];
        $entry = Cache::get($this->providerBalanceCacheKey());
        $meta = is_array($entry) ? $entry : [];
        $pending = (float) ($meta['pending_debit'] ?? 0);
        $prevApi = isset($meta['api_balance']) ? (float) $meta['api_balance'] : $newApi;

        $units = $parsed['units'];
        $price = $parsed['price_per_unit'];

        if ($pending <= 0.0001) {
            $this->rememberProviderBalance($newApi, 'api', $units, $price, $newApi, 0);

            return [
                'balance' => $newApi,
                'units' => $units,
                'price_per_unit' => $price,
            ];
        }

        if ($newApi > $prevApi + 0.01 || $newApi < $prevApi - 0.01) {
            $this->rememberProviderBalance($newApi, 'api', $units, $price, $newApi, 0);

            return [
                'balance' => $newApi,
                'units' => $units,
                'price_per_unit' => $price,
            ];
        }

        $display = max(0, round($newApi - $pending, 4));
        if ($price !== null && $price > 0) {
            $units = round($display / $price, 4);
        }

        $this->rememberProviderBalance($display, 'send_debit', $units, $price, $newApi, $pending);

        return [
            'balance' => $display,
            'units' => $units,
            'price_per_unit' => $price,
        ];
    }

    public function cachedProviderBalance(): ?float
    {
        $meta = $this->cachedProviderWalletMeta();

        return $meta['balance'] ?? null;
    }

    /**
     * @return array{balance: ?float, units: ?float, price_per_unit: ?float}
     */
    public function cachedProviderWalletMeta(): array
    {
        $entry = Cache::get($this->providerBalanceCacheKey());
        if (! is_array($entry)) {
            return ['balance' => null, 'units' => null, 'price_per_unit' => null];
        }

        $balance = $entry['balance'] ?? null;
        $units = $entry['units'] ?? null;
        $price = $entry['price_per_unit'] ?? null;

        return [
            'balance' => $balance !== null && $balance !== '' ? (float) $balance : null,
            'units' => $units !== null && $units !== '' ? (float) $units : null,
            'price_per_unit' => $price !== null && $price !== '' ? (float) $price : null,
        ];
    }

    /**
     * Provider balance for dashboards and module switches — never blocks on HTTP.
     *
     * @return array{ok:bool,balance?:float,units?:float,price_per_unit?:float,error?:string,cached?:bool}
     */
    public function providerBalanceForDisplay(): array
    {
        $meta = $this->cachedProviderWalletMeta();
        if ($meta['balance'] !== null) {
            return [
                'ok' => true,
                'balance' => $meta['balance'],
                'units' => $meta['units'],
                'price_per_unit' => $meta['price_per_unit'],
                'cached' => true,
            ];
        }

        return ['ok' => false, 'error' => 'SMS balance will refresh shortly.'];
    }

    public function dashboardBalanceForDisplay(): float
    {
        $source = strtolower((string) config('bulksms.dashboard_balance_source', 'auto'));
        $source = in_array($source, ['local', 'provider', 'auto'], true) ? $source : 'auto';

        if ($source === 'local') {
            return $this->localWalletBalanceValue();
        }

        if ($source === 'provider') {
            $provider = $this->providerBalanceForDisplay();

            return (float) (($provider['ok'] ?? false) ? ($provider['balance'] ?? 0) : 0);
        }

        if ($this->providerConfigured()) {
            $provider = $this->providerBalanceForDisplay();
            if (($provider['ok'] ?? false) === true) {
                return (float) ($provider['balance'] ?? 0);
            }
        }

        return $this->localWalletBalanceValue();
    }

    public function walletBalanceForDisplay(): string
    {
        return (string) $this->dashboardBalanceForDisplay();
    }

    public function verifyWebhookSignature(string $rawBody, ?string $signature): bool
    {
        $this->applyPortalProviderSettings();
        $secret = trim((string) config('bulksms.webhook_secret', ''));
        $skip = (bool) config('bulksms.webhook_skip_signature', false);

        if ($secret === '') {
            return $skip;
        }

        if ($signature === null || trim($signature) === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $rawBody, $secret);

        return hash_equals($expected, trim($signature));
    }

    public function deliveryReportSecret(): string
    {
        $this->applyPortalProviderSettings();

        return trim((string) config('bulksms.webhook_secret', ''));
    }

    /**
     * @param  array{page?:int,per_page?:int,status?:string}  $filters
     * @return array{ok:bool,error?:string,data?:list<array<string,mixed>>,meta?:array<string,mixed>}
     */
    public function providerSmsHistory(array $filters = []): array
    {
        if ($this->isAfricasTalkingDriver()) {
            return [
                'ok' => false,
                'error' => 'Provider SMS history is not available for the selected gateway.',
                'data' => [],
                'meta' => [],
            ];
        }

        if (! $this->providerConfigured()) {
            return ['ok' => false, 'error' => 'Bulk SMS provider is not configured.', 'data' => [], 'meta' => []];
        }

        $cfg = (array) config('bulksms.provider', []);
        $path = ltrim((string) ($cfg['history_path'] ?? 'sms/history'), '/');
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = \App\Support\ListPageSize::resolve($filters['per_page'] ?? null, 20);
        $query = ['page' => $page, 'per_page' => $perPage];

        $status = strtolower(trim((string) ($filters['status'] ?? '')));
        if ($status !== '' && in_array($status, ['queued', 'sent', 'delivered', 'failed'], true)) {
            $query['status'] = $status;
        }

        $response = $this->providerRequest('get', $this->providerUrl($path), $query);
        if (! ($response['ok'] ?? false)) {
            return [
                'ok' => false,
                'error' => (string) ($response['error'] ?? 'Could not load provider SMS history.'),
                'data' => [],
                'meta' => [],
            ];
        }

        $json = is_array($response['json'] ?? null) ? $response['json'] : [];

        return [
            'ok' => true,
            'data' => is_array($json['data'] ?? null) ? $json['data'] : [],
            'meta' => is_array($json['meta'] ?? null) ? $json['meta'] : [],
        ];
    }

    /**
     * @return array{ok:bool,error?:string,statistics?:array<string,mixed>}
     */
    public function providerSmsStatistics(): array
    {
        if ($this->isAfricasTalkingDriver()) {
            return ['ok' => false, 'error' => 'Provider SMS statistics are not available for the selected gateway.'];
        }

        if (! $this->providerConfigured()) {
            return ['ok' => false, 'error' => 'Bulk SMS provider is not configured.'];
        }

        $cfg = (array) config('bulksms.provider', []);
        $path = ltrim((string) ($cfg['statistics_path'] ?? 'sms/statistics'), '/');
        $response = $this->providerRequest('get', $this->providerUrl($path));
        if (! ($response['ok'] ?? false)) {
            return ['ok' => false, 'error' => (string) ($response['error'] ?? 'Could not load provider SMS statistics.')];
        }

        $json = is_array($response['json'] ?? null) ? $response['json'] : [];

        return ['ok' => true, 'statistics' => $json];
    }

    /**
     * Local send log for expenditure: today, this calendar month, and the last 30 days.
     *
     * @return array{
     *     currency: string,
     *     today: array{sms: int, failed: int, spend: float, priced: int},
     *     month: array{sms: int, failed: int, spend: float, priced: int},
     *     days30: array{sms: int, failed: int, spend: float, priced: int},
     *     days: list<array{day: string, sms: int, failed: int, spend: float, priced: int}>,
     *     recent: list<array{phone: string, status: string, spend: float|null, at: string}>
     * }
     */
    public function smsUsageSummary(string $module = 'property', string $period = 'month', string $status = ''): array
    {
        $empty = ['sms' => 0, 'failed' => 0, 'spend' => 0.0, 'priced' => 0];
        $summary = [
            'currency' => $this->currency(),
            'today' => $empty,
            'month' => $empty,
            'days30' => $empty,
            'days' => [],
            'recent' => [],
        ];

        if (! Schema::hasTable('sms_logs') || ! Schema::hasColumn('sms_logs', 'module')) {
            return $summary;
        }

        $now = now();
        $summary['today'] = $this->smsUsageWindow($module, $now->copy()->startOfDay(), $now->copy()->endOfDay());
        $summary['month'] = $this->smsUsageWindow($module, $now->copy()->startOfMonth(), $now->copy()->endOfMonth());
        $summary['days30'] = $this->smsUsageWindow($module, $now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay());

        [$rangeStart, $rangeEnd] = match ($period) {
            'today' => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
            '30d' => [$now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay()],
            default => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
        };

        $dayRows = SmsLog::query()
            ->where('module', $module)
            ->whereRaw('COALESCE(sent_at, created_at) >= ?', [$rangeStart])
            ->whereRaw('COALESCE(sent_at, created_at) <= ?', [$rangeEnd])
            ->selectRaw('DATE(COALESCE(sent_at, created_at)) as day')
            ->selectRaw("SUM(CASE WHEN status = 'failed' THEN 0 ELSE 1 END) as sms")
            ->selectRaw("SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed")
            ->selectRaw("SUM(CASE WHEN status <> 'failed' AND charged_amount > 0 THEN charged_amount ELSE 0 END) as spend")
            ->selectRaw("SUM(CASE WHEN status <> 'failed' AND charged_amount > 0 THEN 1 ELSE 0 END) as priced")
            ->groupByRaw('DATE(COALESCE(sent_at, created_at))')
            ->orderByDesc('day')
            ->get();

        $summary['days'] = $dayRows->map(fn ($row) => [
            'day' => (string) $row->day,
            'sms' => (int) $row->sms,
            'failed' => (int) $row->failed,
            'spend' => (float) $row->spend,
            'priced' => (int) $row->priced,
        ])->all();

        $status = strtolower(trim($status));
        $recent = SmsLog::query()
            ->where('module', $module)
            ->whereRaw('COALESCE(sent_at, created_at) >= ?', [$rangeStart])
            ->whereRaw('COALESCE(sent_at, created_at) <= ?', [$rangeEnd])
            ->when(in_array($status, ['sent', 'failed'], true), fn ($query) => $query->where('status', $status))
            ->orderByDesc(DB::raw('COALESCE(sent_at, created_at)'))
            ->limit(40)
            ->get(['phone', 'status', 'charged_amount', 'sent_at', 'created_at']);

        $summary['recent'] = $recent->map(function (SmsLog $log) {
            $at = $log->sent_at ?? $log->created_at;

            return [
                'phone' => (string) $log->phone,
                'status' => (string) $log->status,
                'spend' => $log->charged_amount !== null && (float) $log->charged_amount > 0 ? (float) $log->charged_amount : null,
                'at' => $at ? $at->format('Y-m-d H:i') : '',
            ];
        })->all();

        return $summary;
    }

    /**
     * @return array{sms: int, failed: int, spend: float, priced: int}
     */
    private function smsUsageWindow(string $module, \Illuminate\Support\Carbon $start, \Illuminate\Support\Carbon $end): array
    {
        $row = SmsLog::query()
            ->where('module', $module)
            ->whereRaw('COALESCE(sent_at, created_at) >= ?', [$start])
            ->whereRaw('COALESCE(sent_at, created_at) <= ?', [$end])
            ->selectRaw("SUM(CASE WHEN status = 'failed' THEN 0 ELSE 1 END) as sms")
            ->selectRaw("SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed")
            ->selectRaw("SUM(CASE WHEN status <> 'failed' AND charged_amount > 0 THEN charged_amount ELSE 0 END) as spend")
            ->selectRaw("SUM(CASE WHEN status <> 'failed' AND charged_amount > 0 THEN 1 ELSE 0 END) as priced")
            ->first();

        return [
            'sms' => (int) ($row->sms ?? 0),
            'failed' => (int) ($row->failed ?? 0),
            'spend' => (float) ($row->spend ?? 0),
            'priced' => (int) ($row->priced ?? 0),
        ];
    }

    private function providerBalanceCacheKey(): string
    {
        if ($this->isAfricasTalkingDriver()) {
            $username = trim((string) config('bulksms.africastalking.username', 'default'));

            return 'bulksms:provider_balance:at:'.$username;
        }

        $clientId = trim((string) config('bulksms.provider.client_id', 'default'));

        return 'bulksms:provider_balance:'.$clientId;
    }

    /**
     * @return array{ok:bool,balance?:float,units?:float,price_per_unit?:float,error?:string,cached?:bool}
     */
    private function providerBalanceFromCacheOrError(string $error): array
    {
        $meta = $this->cachedProviderWalletMeta();
        if ($meta['balance'] !== null) {
            return [
                'ok' => true,
                'balance' => $meta['balance'],
                'units' => $meta['units'],
                'price_per_unit' => $meta['price_per_unit'],
                'cached' => true,
            ];
        }

        return ['ok' => false, 'error' => $error];
    }

    /**
     * @param  array<string, mixed>  $json
     * @return array{balance: ?float, units: ?float, price_per_unit: ?float}
     */
    private function parseProviderBalanceResponse(array $json): array
    {
        $payload = is_array($json['data'] ?? null) ? $json['data'] : $json;
        $sender = is_array($payload['sender'] ?? null) ? $payload['sender'] : [];
        if ($sender === [] && is_array($json['sender'] ?? null)) {
            $sender = $json['sender'];
        }

        $wallet = is_array($payload['wallet'] ?? null) ? $payload['wallet'] : [];

        $balance = $this->firstNumeric(
            $payload,
            ['balance', 'credit', 'wallet_balance', 'available_balance', 'sms_balance'],
            $json,
            ['balance', 'credit', 'wallet_balance']
        );
        if ($balance === null && $wallet !== []) {
            $balance = $this->firstNumeric($wallet, ['balance', 'available_balance', 'wallet_balance', 'credit'], [], []);
        }

        $units = $this->firstNumeric(
            $payload,
            ['units', 'sms_units', 'available_units', 'credit_units', 'unit_balance', 'bulk_units'],
            $json,
            ['units', 'sms_units', 'available_units']
        );
        if ($units === null) {
            $units = $this->firstNumeric($sender, ['units', 'sms_units', 'available_units', 'bulk_units'], [], []);
        }
        if ($units === null && $wallet !== []) {
            $units = $this->firstNumeric($wallet, ['units', 'sms_units', 'available_units', 'bulk_units'], [], []);
        }

        $price = $this->firstNumeric(
            $payload,
            ['price_per_unit', 'price_per_sms', 'unit_price', 'cost_per_unit', 'price', 'sms_price', 'price_unit'],
            $json,
            ['price_per_unit', 'price_per_sms', 'unit_price', 'price_unit']
        );
        if ($price === null) {
            $price = $this->firstNumeric($sender, ['price_per_unit', 'price_per_sms', 'unit_price', 'price_unit', 'price'], [], []);
        }
        if ($price === null && $wallet !== []) {
            $price = $this->firstNumeric($wallet, ['price_per_unit', 'price_per_sms', 'unit_price', 'price_unit', 'price'], [], []);
        }

        if ($price === null && $balance !== null && $balance > 0 && $units !== null && $units > 0) {
            $price = round($balance / $units, 4);
        }

        return [
            'balance' => $balance,
            'units' => $units,
            'price_per_unit' => $price,
        ];
    }

    /**
     * @param  array<string, mixed>  $primary
     * @param  list<string>  $primaryKeys
     * @param  array<string, mixed>  $fallback
     * @param  list<string>  $fallbackKeys
     */
    private function firstNumeric(array $primary, array $primaryKeys, array $fallback, array $fallbackKeys): ?float
    {
        foreach ($primaryKeys as $key) {
            $raw = $primary[$key] ?? null;
            if ($raw !== null && $raw !== '') {
                return (float) $raw;
            }
        }
        foreach ($fallbackKeys as $key) {
            $raw = $fallback[$key] ?? null;
            if ($raw !== null && $raw !== '') {
                return (float) $raw;
            }
        }

        return null;
    }

    /**
     * @param  array{balance: ?float, units: ?float, price_per_unit: ?float}  $parsed
     * @return array{ok: true, balance: float, units?: float, price_per_unit?: float}
     */
    private function providerBalanceResultFromParsed(array $parsed): array
    {
        $result = ['ok' => true, 'balance' => (float) $parsed['balance']];
        if ($parsed['units'] !== null && $parsed['units'] > 0) {
            $result['units'] = (float) $parsed['units'];
        }
        if ($parsed['price_per_unit'] !== null && $parsed['price_per_unit'] > 0) {
            $result['price_per_unit'] = (float) $parsed['price_per_unit'];
        }

        return $result;
    }

    public function minTopupAmount(): float
    {
        return max(1.0, (float) config('bulksms.provider.min_topup_amount', 10));
    }

    public function maxTopupAmount(): float
    {
        return max($this->minTopupAmount(), (float) config('bulksms.provider.max_topup_amount', 50000));
    }

    /**
     * @return array{
     *   enabled: bool,
     *   min_amount: float,
     *   currency: string,
     *   payment_method: string,
     *   error: string|null
     * }
     */
    public function topupUiConfig(): array
    {
        if (! $this->walletTopupConfigured()) {
            return [
                'enabled' => false,
                'min_amount' => $this->minTopupAmount(),
                'max_amount' => $this->maxTopupAmount(),
                'currency' => $this->currency(),
                'payment_method' => 'mpesa',
                'error' => 'Agency wallet M-Pesa top-up is not configured by the platform.',
            ];
        }

        return [
            'enabled' => true,
            'min_amount' => $this->minTopupAmount(),
            'max_amount' => $this->maxTopupAmount(),
            'currency' => $this->currency(),
            'payment_method' => 'mpesa',
            'error' => null,
        ];
    }

    /**
     * Initiate Pradytec wallet top-up via M-Pesa STK (provider paybill).
     *
     * @return array{
     *   ok: bool,
     *   error?: string,
     *   status?: string,
     *   message?: string,
     *   transaction_id?: string,
     *   checkout_request_id?: string,
     *   amount?: float,
     *   phone_number?: string
     * }
     */
    public function initiateProviderTopup(float $amount, string $phoneNumber): array
    {
        if (! $this->walletTopupConfigured()) {
            return ['ok' => false, 'error' => 'Agency wallet M-Pesa top-up is not configured by the platform.'];
        }

        $min = $this->minTopupAmount();
        $max = $this->maxTopupAmount();
        $amount = round($amount, 2);
        if ($amount < $min) {
            return [
                'ok' => false,
                'error' => sprintf('Minimum top-up is %s %s.', number_format($min, 2), $this->currency()),
            ];
        }
        if ($amount > $max) {
            return [
                'ok' => false,
                'error' => sprintf('Maximum top-up is %s %s.', number_format($max, 2), $this->currency()),
            ];
        }

        $digits = preg_replace('/\D+/', '', trim($phoneNumber)) ?? '';
        $normalized = $this->normalizePhone($digits);
        if ($normalized === null) {
            return ['ok' => false, 'error' => 'Enter a valid Safaricom number (e.g. 07XXXXXXXX).'];
        }

        $cfg = (array) config('bulksms.provider', []);
        $topupPath = ltrim((string) ($cfg['topup_path'] ?? 'wallet/topup'), '/');
        $url = $this->providerUrl($topupPath);

        $response = $this->providerRequest('post', $url, [
            'amount' => (int) ceil($amount),
            'payment_method' => 'mpesa',
            'phone_number' => $normalized,
        ], [
            'timeout' => (int) ($cfg['topup_timeout_seconds'] ?? 25),
            'connect_timeout' => (int) ($cfg['topup_connect_timeout_seconds'] ?? 5),
        ]);

        if (! ($response['ok'] ?? false)) {
            return [
                'ok' => false,
                'error' => (string) ($response['error'] ?? 'Could not initiate M-Pesa top-up.'),
            ];
        }

        $json = is_array($response['json'] ?? null) ? $response['json'] : [];
        $status = strtolower((string) ($json['status'] ?? ''));
        if (! in_array($status, ['pending', 'success', 'completed', 'processing'], true)) {
            return [
                'ok' => false,
                'error' => (string) ($json['message'] ?? 'Provider rejected the top-up request.'),
            ];
        }

        return [
            'ok' => true,
            'status' => $status,
            'message' => (string) ($json['message'] ?? 'Please check your phone for the M-Pesa prompt.'),
            'transaction_id' => (string) ($json['transaction_id'] ?? ''),
            'checkout_request_id' => (string) ($json['checkout_request_id'] ?? ''),
            'amount' => (float) ($json['amount'] ?? $amount),
            'phone_number' => $normalized,
        ];
    }

    private function walletTopupConfigured(): bool
    {
        // Agency wallet funding uses the platform's collection gateway, which
        // is independent of the agency's selected SMS delivery provider.
        $cfg = (array) config('bulksms.provider', []);
        return filled($cfg['api_url'] ?? null)
            && filled($cfg['client_id'] ?? null)
            && filled($cfg['api_key'] ?? null)
            && filled($cfg['topup_path'] ?? 'wallet/topup');
    }

    /**
     * @return array{ok:bool,error?:string,transaction?:array<string,mixed>}
     */
    public function providerTopupStatus(string $transactionId): array
    {
        $transactionId = trim($transactionId);
        if ($transactionId === '') {
            return ['ok' => false, 'error' => 'Missing transaction id.'];
        }

        if (! $this->walletTopupConfigured()) {
            return ['ok' => false, 'error' => 'Agency wallet M-Pesa top-up is not configured by the platform.'];
        }

        $url = $this->providerUrl('wallet/topup/'.rawurlencode($transactionId));
        $response = $this->providerRequest('get', $url);
        if (! ($response['ok'] ?? false)) {
            return ['ok' => false, 'error' => (string) ($response['error'] ?? 'Could not load top-up status.')];
        }

        $json = is_array($response['json'] ?? null) ? $response['json'] : [];

        return ['ok' => true, 'transaction' => $json];
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function recentProviderTopups(int $limit = 5): array
    {
        if (! $this->walletTopupConfigured()) {
            return [];
        }

        $cfg = (array) config('bulksms.provider', []);
        $path = ltrim((string) ($cfg['transactions_path'] ?? 'wallet/transactions'), '/');
        $response = $this->providerRequest('get', $this->providerUrl($path));
        if (! ($response['ok'] ?? false)) {
            return [];
        }

        $json = is_array($response['json'] ?? null) ? $response['json'] : [];
        $rows = is_array($json['data'] ?? null) ? $json['data'] : [];

        return collect($rows)
            ->filter(fn ($row) => is_array($row))
            ->take(max(1, $limit))
            ->values()
            ->all();
    }

    /**
     * @param  array<string,mixed>  $payload
     * @return array{ok:bool,json?:array<string,mixed>|null,error?:string,status?:int}
     */
    /**
     * @param  array<string,mixed>  $payload
     * @param  array{timeout?:int,connect_timeout?:int}  $options
     */
    private function providerRequest(string $method, string $url, array $payload = [], array $options = []): array
    {
        $cfg = (array) config('bulksms.provider', []);
        $apiKey = trim((string) ($cfg['api_key'] ?? ''));
        $verify = (bool) ($cfg['verify_ssl'] ?? true);
        $timeout = (int) ($options['timeout'] ?? ($cfg['timeout_seconds'] ?? 20));
        $connectTimeout = (int) ($options['connect_timeout'] ?? 5);

        try {
            $http = Http::timeout(max(5, $timeout))
                ->connectTimeout(max(2, $connectTimeout))
                ->withOptions(['verify' => $verify])
                ->withHeaders([
                    'X-API-KEY' => $apiKey,
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                ]);

            $response = strtolower($method) === 'get'
                ? $http->get($url, $payload)
                : $http->post($url, $payload);

            $json = $response->json();
            if (! $response->ok() || ! is_array($json)) {
                if ($verify && str_contains((string) $response->body(), 'cURL error 60')) {
                    $http = Http::timeout(max(5, $timeout))
                        ->connectTimeout(max(2, $connectTimeout))
                        ->withOptions(['verify' => false])
                        ->withHeaders([
                            'X-API-KEY' => $apiKey,
                            'Accept' => 'application/json',
                            'Content-Type' => 'application/json',
                        ]);
                    $response = strtolower($method) === 'get'
                        ? $http->get($url, $payload)
                        : $http->post($url, $payload);
                    $json = $response->json();
                }
            }

            if (! $response->ok() || ! is_array($json)) {
                $message = is_array($json) ? (string) ($json['message'] ?? '') : '';
                if ($message === '' && is_array($json) && isset($json['errors']) && is_array($json['errors'])) {
                    $message = collect($json['errors'])
                        ->flatten()
                        ->filter(fn ($v) => is_string($v) && trim($v) !== '')
                        ->implode(' ');
                }

                return [
                    'ok' => false,
                    'status' => $response->status(),
                    'error' => $message !== '' ? $message : 'Provider request failed: '.$response->status(),
                ];
            }

            return ['ok' => true, 'json' => $json, 'status' => $response->status()];
        } catch (Throwable $e) {
            Log::warning('Bulk SMS provider request failed', [
                'method' => $method,
                'url' => $url,
                'message' => $e->getMessage(),
            ]);

            return ['ok' => false, 'error' => 'Provider request failed: '.$e->getMessage()];
        }
    }

    private function providerUrl(string $path): string
    {
        $cfg = (array) config('bulksms.provider', []);
        $apiUrl = rtrim((string) ($cfg['api_url'] ?? ''), '/');
        $clientId = trim((string) ($cfg['client_id'] ?? ''));
        $path = ltrim($path, '/');

        return $apiUrl.'/'.$clientId.'/'.$path;
    }

    public function costPerSms(): float
    {
        if (in_array($this->smsDriver(), ['twilio', 'infobip', 'vonage', 'advanta', 'celcom'], true)) {
            return $this->configuredCostFallback();
        }
        if ($this->isAfricasTalkingDriver()) {
            return $this->africasTalkingUnitCost();
        }

        $meta = $this->cachedProviderWalletMeta();
        if (($meta['balance'] ?? null) !== null || ($meta['units'] ?? null) !== null || ($meta['price_per_unit'] ?? null) !== null) {
            return $this->resolveCostPerUnit(
                isset($meta['price_per_unit']) ? (float) $meta['price_per_unit'] : null,
                isset($meta['balance']) ? (float) $meta['balance'] : null,
                isset($meta['units']) ? (float) $meta['units'] : null,
            );
        }

        if ($this->providerConfigured()) {
            $provider = $this->providerBalanceForDisplay();
            if ($provider['ok'] ?? false) {
                return $this->resolveCostPerUnit(
                    isset($provider['price_per_unit']) ? (float) $provider['price_per_unit'] : null,
                    isset($provider['balance']) ? (float) $provider['balance'] : null,
                    isset($provider['units']) ? (float) $provider['units'] : null,
                );
            }
        }

        return $this->configuredCostFallback();
    }

    /** Poll a provider's message-level delivery report for a sent agency SMS. */
    public function queryGatewayDelivery(string $provider, string $providerMessageId, ?int $workspaceUserId = null): array
    {
        $provider = strtolower(trim($provider));
        if (! in_array($provider, ['advanta', 'celcom'], true) || trim($providerMessageId) === '') {
            return ['ok' => false, 'error' => 'Unsupported provider delivery lookup.'];
        }
        $ownerId = $this->workspaceOwnerId($workspaceUserId);
        $this->applyPortalProviderSettings($ownerId);
        $cfg = (array) config('bulksms.'.$provider, []);
        $apiKey = trim((string) ($cfg['api_key'] ?? ''));
        $partnerId = trim((string) ($cfg['partner_id'] ?? ''));
        if ($apiKey === '' || $partnerId === '') return ['ok' => false, 'error' => $this->providerLabel().' credentials are incomplete.'];
        $baseUrl = rtrim((string) ($cfg['api_url'] ?? ($provider === 'advanta' ? 'https://quicksms.advantasms.com' : 'https://isms.celcomafrica.com')), '/');
        try {
            $response = Http::timeout((int) ($cfg['timeout_seconds'] ?? 20))->acceptJson()->post($baseUrl.'/api/services/getdlr/', [
                'apikey' => $apiKey, 'partnerID' => $partnerId, 'messageID' => $providerMessageId,
            ]);
            $payload = $response->json();
            if (! $response->successful() || ! is_array($payload)) return ['ok' => false, 'error' => $this->providerLabel().' DLR request failed.'];
            $description = strtolower(trim((string) ($payload['delivery-description'] ?? $payload['description'] ?? $payload['status'] ?? '')));
            $status = match ($description) {
                'deliveredtoterminal', 'delivered', 'success', 'successful' => 'delivered',
                'absentsubscriber', 'deliveryimpossible', 'unknown', 'sendername blacklisted', 'failed', 'failure' => 'failed',
                'senttonetwork', 'scheduled', 'queued', 'pending' => 'sent',
                default => null,
            };
            return $status ? ['ok' => true, 'status' => $status, 'payload' => $payload] : ['ok' => false, 'error' => 'Provider has no final delivery report yet.', 'payload' => $payload];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => $this->providerLabel().' DLR request failed: '.$e->getMessage()];
        }
    }

    /**
     * Resolve outbound SMS tariff: explicit provider price, else balance ÷ units, else config fallback (default 0.60 KES).
     */
    public function resolveCostPerUnit(?float $pricePerUnit, ?float $balance, ?float $units): float
    {
        if ($pricePerUnit !== null && $pricePerUnit > 0) {
            return max(0.0001, round($pricePerUnit, 4));
        }

        if ($balance !== null && $balance > 0 && $units !== null && $units > 0) {
            return max(0.0001, round($balance / $units, 4));
        }

        return $this->configuredCostFallback();
    }

    private function configuredCostFallback(): float
    {
        return max(0.0001, (float) config('bulksms.cost_per_sms', 0.6));
    }

    /**
     * Africa's Talking does not use the Pradytec 0.60 fallback.
     * Returns 0 when no Africa's Talking tariff is configured.
     */
    private function africasTalkingUnitCost(): float
    {
        $cost = (float) config('bulksms.africastalking.cost_per_sms', 0);

        return $cost > 0 ? round($cost, 4) : $this->configuredCostFallback();
    }

    public function currency(): string
    {
        return (string) config('bulksms.currency', 'KES');
    }

    /**
     * @return list<string>
     */
    public function normalizeRecipientList(string $raw): array
    {
        $parts = preg_split('/[\r\n,;]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $out = [];
        foreach ($parts as $p) {
            $digits = preg_replace('/\D+/', '', trim($p));
            if ($digits === '' || strlen($digits) < 9) {
                continue;
            }
            $normalized = $this->normalizePhone($digits);
            if ($normalized !== null) {
                $out[] = $normalized;
            }
        }

        return array_values(array_unique($out));
    }

    public function walletBalance(): string
    {
        return (string) $this->dashboardBalance();
    }

    public function dashboardBalance(): float
    {
        $source = strtolower((string) config('bulksms.dashboard_balance_source', 'auto'));
        $source = in_array($source, ['local', 'provider', 'auto'], true) ? $source : 'auto';

        if ($source === 'local') {
            return $this->localWalletBalanceValue();
        }

        if ($source === 'provider') {
            $provider = $this->providerBalance();

            return (float) ($provider['ok'] ?? false ? ($provider['balance'] ?? 0) : 0);
        }

        // auto: prefer provider when configured and reachable, then fallback to local.
        if ($this->providerConfigured()) {
            $provider = $this->providerBalance();
            if (($provider['ok'] ?? false) === true) {
                return (float) ($provider['balance'] ?? 0);
            }
        }

        return $this->localWalletBalanceValue();
    }

    /**
     * @return array{ok:bool,error?:string,required?:float,available?:float,currency?:string}
     */
    public function canAffordRecipients(int $recipientCount): array
    {
        if ($recipientCount < 1) {
            return ['ok' => false, 'error' => 'Add at least one recipient.'];
        }

        return $this->assertSufficientBalance($recipientCount);
    }

    /**
     * Structured SMS wallet info for compose screens (property + loan modules).
     *
     * @return array{
     *   balance: float,
     *   cost_per_sms: float,
     *   currency: string,
     *   billing_mode: string,
     *   balance_source: string,
     *   max_recipients: int,
     *   can_send_one: bool,
     *   status: string,
     *   headline: string,
     *   detail: string|null,
     *   provider_ok: bool,
     *   provider_error: string|null
     * }
     */
    public function walletStatusForUi(): array
    {
        $provider = $this->providerConfigured()
            ? $this->providerBalance()
            : ['ok' => false, 'error' => 'Provider not configured.'];

        return $this->buildWalletStatusForUi($provider, $this->dashboardBalance());
    }

    public function walletStatusForDisplay(): array
    {
        $provider = $this->providerConfigured()
            ? $this->providerBalanceForDisplay()
            : ['ok' => false, 'error' => 'Provider not configured.'];

        return $this->buildWalletStatusForUi($provider, $this->dashboardBalanceForDisplay());
    }

    /**
     * @param  array{ok?:bool,balance?:float,units?:float,price_per_unit?:float,error?:string}  $provider
     * @return array<string, mixed>
     */
    private function buildWalletStatusForUi(array $provider, float $balance): array
    {
        $currency = $this->currency();
        $mode = $this->billingMode();
        if ($this->isAfricasTalkingDriver()) {
            // Show the agency's spendable credits even when the provider API
            // can also report the shared upstream account balance.
            $balance = $this->localWalletBalanceValue();
        }
        if (in_array($this->smsDriver(), ['twilio', 'infobip', 'vonage', 'advanta', 'celcom'], true)) {
            $configured = $this->providerConfigured();
            $label = $this->providerLabel();
            $localBalance = $this->localWalletBalanceValue();
            $cost = $this->costPerSms();
            $maxRecipients = $cost > 0 ? (int) floor($localBalance / $cost) : 0;
            $canSend = $configured && $maxRecipients >= 1;
            return [
                'balance' => $localBalance, 'provider_label' => $label, 'cost_per_sms' => $cost,
                'cost_source' => 'Agency wallet tariff; upstream gateway billed separately', 'provider_units' => null,
                'currency' => $currency, 'billing_mode' => $mode, 'balance_source' => 'Agency SMS wallet',
                'max_recipients' => $maxRecipients, 'can_send_one' => $canSend, 'status' => ! $configured ? 'not_configured' : ($canSend ? 'ok' : 'empty'),
                'headline' => ! $configured ? $label.' account not configured' : ($canSend ? 'Agency SMS wallet available' : 'Insufficient agency SMS credits'),
                'detail' => ! $configured ? 'Complete the provider credentials in SMS Settings before sending.' : sprintf('Messages are billed to the configured %s gateway and charged against this agency wallet at %s %s each.', $label, number_format($cost, 2), $currency),
                'provider_ok' => $configured, 'provider_error' => $configured ? null : $label.' credentials are incomplete.',
                'balance_updated_at' => null, 'balance_pending_debit' => null,
            ];
        }
        $source = strtolower((string) config('bulksms.dashboard_balance_source', 'auto'));
        $source = in_array($source, ['local', 'provider', 'auto'], true) ? $source : 'auto';

        $providerOk = ($provider['ok'] ?? false) === true;
        $providerError = $providerOk ? null : (string) ($provider['error'] ?? 'Could not load provider SMS balance.');
        $providerLabel = $this->providerLabel();
        if ($this->isAfricasTalkingDriver()) {
            $cost = $this->africasTalkingUnitCost();
        } elseif ($providerOk) {
            $cost = $this->resolveCostPerUnit(
                isset($provider['price_per_unit']) ? (float) $provider['price_per_unit'] : null,
                isset($provider['balance']) ? (float) $provider['balance'] : null,
                isset($provider['units']) ? (float) $provider['units'] : null,
            );
        } else {
            $cost = $this->configuredCostFallback();
        }

        $agencyMeteredGateway = in_array($this->smsDriver(), ['africastalking', 'twilio', 'infobip', 'vonage', 'advanta', 'celcom'], true);
        $needsProviderBalance = ! $agencyMeteredGateway && (in_array($mode, ['provider', 'both'], true)
            || $source === 'provider'
            || ($source === 'auto' && $this->providerConfigured()));

        $balanceKnown = ! ($needsProviderBalance && ! $providerOk);
        $providerUnits = ($provider['units'] ?? null);
        if ($this->isAfricasTalkingDriver() && $cost <= 0) {
            $providerUnits = null;
            $maxRecipients = $providerOk && $balance > 0 ? null : 0;
        } elseif ($providerOk && $providerUnits !== null && (float) $providerUnits > 0 && ! $this->isAfricasTalkingDriver()) {
            $maxRecipients = (int) floor((float) $providerUnits);
        } else {
            $maxRecipients = $cost > 0 ? (int) floor($balance / $cost) : 0;
        }
        $canSendOne = $maxRecipients === null ? ($providerOk && $balance > 0) : $maxRecipients >= 1;
        $lowThreshold = max(5, (int) config('bulksms.low_balance_recipient_threshold', 10));
        $lowAmountThreshold = max(0, (float) PropertyPortalSetting::getWorkspaceValue('sms_low_balance_threshold_amount', '500', $this->smsWorkspaceUserId));

        if (! $balanceKnown) {
            $status = 'unknown';
            $headline = 'SMS balance could not be verified';
            $detail = $providerError.' Sending may fail until balance is reachable or the provider account is topped up.';
        } elseif (! $canSendOne) {
            $status = 'empty';
            $headline = 'Insufficient SMS balance';
            $detail = sprintf(
                'You need at least %s %s to send one SMS. Available: %s %s. Top up your Bulk SMS wallet/provider account before composing messages.',
                number_format($cost, 2),
                $currency,
                number_format($balance, 2),
                $currency
            );
        } elseif (($maxRecipients !== null && $maxRecipients <= $lowThreshold)
            || ($lowAmountThreshold > 0 && $balance <= $lowAmountThreshold)) {
            $status = 'low';
            $headline = 'Low SMS balance';
            $detail = sprintf(
                'About %d SMS remaining (%s %s available at %s %s each). Top up soon to avoid failed sends.',
                $maxRecipients,
                number_format($balance, 2),
                $currency,
                number_format($cost, 2),
                $currency
            );
        } else {
            $status = 'ok';
            $headline = 'SMS balance available';
            if ($maxRecipients === null) {
                $detail = sprintf(
                    '%s account has %s %s. Sends use that balance.',
                    $providerLabel,
                    number_format($balance, 2),
                    $currency
                );
            } else {
                $detail = sprintf(
                    'About %d SMS can be sent (%s %s available at %s %s each).',
                    $maxRecipients,
                    number_format($balance, 2),
                    $currency,
                    number_format($cost, 2),
                    $currency
                );
            }
        }

        $balanceSourceLabel = match (true) {
            $this->isAfricasTalkingDriver() => 'Agency SMS wallet',
            $source === 'provider' || ($source === 'auto' && $providerOk) => 'SMS provider account',
            default => 'Local SMS wallet',
        };

        $costSource = match (true) {
            $this->isAfricasTalkingDriver() && $cost > 0 => 'Agency wallet tariff (upstream provider billed separately)',
            $this->isAfricasTalkingDriver() => 'Agency wallet tariff not configured',
            $providerOk && ($provider['price_per_unit'] ?? 0) > 0 => 'Provider tariff',
            $providerOk && ($provider['units'] ?? 0) > 0 && ($provider['balance'] ?? 0) > 0 => 'Derived from provider balance ÷ units',
            default => 'Configured fallback (set BULKSMS_COST_PER_SMS to match CRM Price/Unit)',
        };

        $cacheEntry = Cache::get($this->providerBalanceCacheKey());
        $pendingDebit = is_array($cacheEntry) ? (float) ($cacheEntry['pending_debit'] ?? 0) : 0.0;
        $balanceUpdatedAt = is_array($cacheEntry) ? ($cacheEntry['updated_at'] ?? null) : null;

        return [
            'balance' => round($balance, 2),
            'provider_label' => $providerLabel,
            'cost_per_sms' => round($cost, 4),
            'cost_source' => $costSource,
            'provider_units' => $providerOk && $providerUnits !== null ? round((float) $providerUnits, 2) : null,
            'currency' => $currency,
            'billing_mode' => $mode,
            'balance_source' => $balanceSourceLabel,
            'max_recipients' => $maxRecipients,
            'can_send_one' => $canSendOne,
            'status' => $status,
            'headline' => $headline,
            'detail' => $detail,
            'provider_ok' => $providerOk,
            'provider_error' => $providerError,
            'balance_updated_at' => $balanceUpdatedAt,
            'balance_pending_debit' => $pendingDebit > 0 ? round($pendingDebit, 2) : null,
        ];
    }

    /**
     * @return array{ok:bool,error?:string,required?:float,available?:float,currency?:string}
     */
    private function assertSufficientBalance(int $recipientCount): array
    {
        $cost = $this->costPerSms();
        $tariffKnown = $cost > 0;
        $total = $tariffKnown ? round($recipientCount * $cost, 4) : 0.0;
        $mode = $this->billingMode();
        $available = null;

        if (in_array($mode, ['local_wallet', 'both'], true)) {
            $localBal = $this->localWalletBalanceValue();
            if ($localBal < $total) {
                return [
                    'ok' => false,
                    'error' => sprintf(
                        'Insufficient local SMS wallet balance. Need %s %s for %d message(s); available %s %s.',
                        number_format($total, 2),
                        $this->currency(),
                        $recipientCount,
                        number_format($localBal, 2),
                        $this->currency()
                    ),
                    'required' => $total,
                    'available' => $localBal,
                    'currency' => $this->currency(),
                ];
            }
            $available = $localBal;
        }

        if (in_array($this->smsDriver(), ['africastalking', 'twilio', 'infobip', 'vonage', 'advanta', 'celcom'], true)) {
            return $this->providerConfigured()
                ? ['ok' => true, 'required' => $total, 'available' => $available, 'currency' => $this->currency()]
                : ['ok' => false, 'error' => $this->providerLabel().' credentials are incomplete.'];
        }

        if (in_array($mode, ['provider', 'both'], true)) {
            if (in_array($this->smsDriver(), ['twilio', 'infobip', 'vonage', 'advanta', 'celcom'], true)) {
                return $this->providerConfigured()
                    ? ['ok' => true, 'required' => $total, 'available' => $available, 'currency' => $this->currency()]
                    : ['ok' => false, 'error' => $this->providerLabel().' credentials are incomplete.'];
            }
            $bal = $this->providerBalance();
            if (! ($bal['ok'] ?? false)) {
                return [
                    'ok' => false,
                    'error' => $bal['error'] ?? 'Could not verify provider balance.',
                    'required' => $total,
                    'currency' => $this->currency(),
                ];
            }
            $providerBal = (float) ($bal['balance'] ?? 0);
            if (! $tariffKnown && $providerBal <= 0) {
                return [
                    'ok' => false,
                    'error' => sprintf(
                        'Insufficient %s balance. The account has %s %s.',
                        $this->providerLabel(),
                        number_format($providerBal, 2),
                        $this->currency()
                    ),
                    'required' => 0,
                    'available' => $providerBal,
                    'currency' => $this->currency(),
                ];
            }
            if ($tariffKnown && $providerBal < $total) {
                return [
                    'ok' => false,
                    'error' => sprintf(
                        'Insufficient %s balance. Need %s %s for %d message(s); available %s %s.',
                        $this->providerLabel(),
                        number_format($total, 2),
                        $this->currency(),
                        $recipientCount,
                        number_format($providerBal, 2),
                        $this->currency()
                    ),
                    'required' => $total,
                    'available' => $providerBal,
                    'currency' => $this->currency(),
                ];
            }
            $available = $providerBal;
        }

        return [
            'ok' => true,
            'required' => $total,
            'available' => $available,
            'currency' => $this->currency(),
        ];
    }

    /**
     * @param  list<string>  $phones
     * @return array{ok: bool, error?: string, sent?: int, charged?: float}
     */
    public function sendNow(
        string $message,
        array $phones,
        ?int $userId = null,
        ?int $scheduleId = null,
        ?string $module = null,
        bool $verifyBalance = true
    ): array {
        $this->smsWorkspaceUserId = $this->workspaceOwnerId($userId);
        $this->applyPortalProviderSettings($this->smsWorkspaceUserId);
        if ($phones === []) {
            return ['ok' => false, 'error' => 'Add at least one valid phone number.'];
        }

        $cost = $this->costPerSms();
        $total = round(count($phones) * $cost, 4);

        return DB::transaction(function () use ($message, $phones, $userId, $scheduleId, $cost, $total, $module, $verifyBalance) {
            $mode = $this->billingMode();
            $resolvedModule = $module ? strtolower(trim($module)) : null;
            if ($resolvedModule === null && $scheduleId !== null) {
                $resolvedModule = SmsSchedule::query()->whereKey($scheduleId)->value('module');
                $resolvedModule = $resolvedModule ? strtolower(trim((string) $resolvedModule)) : null;
            }

            if ($verifyBalance) {
                $afford = $this->assertSufficientBalance(count($phones));
                if (! ($afford['ok'] ?? false)) {
                    return [
                        'ok' => false,
                        'error' => $this->presentErrorForAgent((string) ($afford['error'] ?? 'Insufficient SMS balance.')),
                    ];
                }
            }

            /** @var SmsWallet|null $wallet */
            $wallet = null;
            if (in_array($mode, ['local_wallet', 'both'], true)) {
                $resolvedWallet = SmsWallet::forWorkspace($this->smsWorkspaceUserId);
                $wallet = SmsWallet::query()->whereKey($resolvedWallet->id)->lockForUpdate()->firstOrFail();
                if ($verifyBalance && (float) $wallet->balance + 0.0001 < $total) {
                    return ['ok' => false, 'error' => $this->presentErrorForAgent(sprintf(
                        'Insufficient local SMS wallet balance. Need %s %s; available %s %s.',
                        number_format($total, 2), $this->currency(), number_format((float) $wallet->balance, 2), $this->currency()
                    ))];
                }
            }

            $send = $this->sendViaProvider($message, $phones);
            if (! $send['ok']) {
                return [
                    'ok' => false,
                    'error' => $this->presentErrorForAgent((string) ($send['error'] ?? 'Could not send messages.')),
                ];
            }

            $now = now();
            $chargedTotal = 0.0;
            foreach ($phones as $phone) {
                $phoneStatus = (array) ($send['per_phone'][$phone] ?? []);
                $status = (string) ($phoneStatus['status'] ?? 'sent');
                $providerId = (string) ($phoneStatus['provider_message_id'] ?? '');
                $providerCost = isset($phoneStatus['cost']) ? (float) $phoneStatus['cost'] : 0.0;
                $charged = $providerCost > 0
                    ? round($providerCost, 4)
                    : ($status === 'failed' || $cost <= 0 ? null : $cost);
                if ($charged !== null && $status !== 'failed') {
                    $chargedTotal += (float) $charged;
                }

                SmsLog::create([
                    'user_id' => $userId,
                    'sms_schedule_id' => $scheduleId,
                    'module' => $resolvedModule,
                    'phone' => $phone,
                    'message' => $message,
                    'status' => $status === 'failed' ? 'failed' : 'sent',
                    'provider' => $this->smsDriver() === 'pradytec' ? 'bulksms' : $this->smsDriver(),
                    'provider_message_id' => $providerId ?: null,
                    'delivery_status' => $status === 'failed' ? 'failed' : ($providerId !== '' ? 'pending' : null),
                    'error' => $status === 'failed' ? (string) ($phoneStatus['error'] ?? 'Provider send failed') : null,
                    'charged_amount' => $charged,
                    'sent_at' => $status === 'failed' ? null : $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

            }

            if (in_array($mode, ['provider', 'both'], true) && ! in_array($this->smsDriver(), ['africastalking', 'twilio', 'infobip', 'vonage', 'advanta', 'celcom'], true)) {
                $this->debitCachedProviderBalance($chargedTotal > 0 ? $chargedTotal : $total);
            }

            if ($wallet !== null && in_array($mode, ['local_wallet', 'both'], true)) {
                $acceptedCount = count(array_filter($send['per_phone'] ?? [], fn ($row) => ($row['status'] ?? 'sent') !== 'failed'));
                $walletDebit = round($acceptedCount * $cost, 2);
                $wallet->balance = round((float) $wallet->balance - $walletDebit, 2);
                $wallet->save();

                SmsWalletTransaction::query()->create([
                    'sms_wallet_id' => $wallet->id,
                    'direction' => 'debit',
                    'entry_type' => 'send_now',
                    'amount' => $walletDebit,
                    'reference' => $scheduleId ? ('SCH-'.$scheduleId) : null,
                    'notes' => sprintf(
                        'Wallet debit for %d SMS message(s) via sendNow.',
                        $acceptedCount
                    ),
                    'meta' => [
                        'schedule_id' => $scheduleId,
                        'recipient_count' => $acceptedCount,
                        'charged_per_sms' => $cost,
                        'currency' => $this->currency(),
                    ],
                    'created_by' => $userId ?? Auth::id(),
                ]);
            }

            $acceptedCount = count(array_filter($send['per_phone'] ?? [], fn ($row) => ($row['status'] ?? 'sent') !== 'failed'));
            return [
                'ok' => true,
                'sent' => (int) ($send['sent'] ?? $acceptedCount),
                'charged' => round($acceptedCount * $cost, 2),
                'provider' => $this->smsDriver() === 'pradytec' ? 'bulksms' : $this->smsDriver(),
                'per_phone' => $send['per_phone'] ?? [],
            ];
        });
    }

    /**
     * @param  list<string>  $phones
     * @return array{ok:bool,error?:string,sent?:int,per_phone?:array<string,array<string,mixed>>}
     */
    private function sendViaProvider(string $message, array $phones): array
    {
        if ($this->isAfricasTalkingDriver()) {
            return $this->sendViaAfricasTalking($message, $phones);
        }
        if ($this->smsDriver() === 'twilio') return $this->sendViaTwilio($message, $phones);
        if ($this->smsDriver() === 'infobip') return $this->sendViaInfobip($message, $phones);
        if ($this->smsDriver() === 'vonage') return $this->sendViaVonage($message, $phones);
        if (in_array($this->smsDriver(), ['advanta', 'celcom'], true)) return $this->sendViaKenyanPartnerGateway($message, $phones);

        $cfg = (array) config('bulksms.provider', []);
        $apiUrl = rtrim((string) ($cfg['api_url'] ?? ''), '/');
        $clientId = trim((string) ($cfg['client_id'] ?? ''));
        $apiKey = trim((string) ($cfg['api_key'] ?? ''));
        $senderId = trim((string) ($cfg['sender_id'] ?? ''));

        if ($apiUrl === '' || $clientId === '' || $apiKey === '' || $senderId === '') {
            return ['ok' => false, 'error' => 'Bulk SMS provider is not configured. Set BULKSMS_API_URL, BULKSMS_CLIENT_ID, BULKSMS_API_KEY and BULKSMS_SENDER_ID.'];
        }

        try {
            $verifyCfg = (bool) ($cfg['verify_ssl'] ?? true);
            $http = Http::timeout((int) ($cfg['timeout_seconds'] ?? 20))
                ->withOptions(['verify' => $verifyCfg])
                ->withHeaders([
                    // Provider docs show both X-API-KEY and X-API-Key; keep uppercase to match auth behavior.
                    'X-API-KEY' => $apiKey,
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ]);

            // Prefer unified Messages API for single-recipient sends per provider docs:
            // POST /api/{client_id}/messages/send with { client_id, channel, recipient, sender, body }
            if (count($phones) === 1) {
                $endpoint = $apiUrl.'/'.$clientId.'/messages/send';
                $payload = [
                    'client_id' => (int) $clientId,
                    'channel' => 'sms',
                    'recipient' => (string) $phones[0],
                    'sender' => $senderId,
                    'body' => $message,
                ];
                $response = $http->post($endpoint, $payload);
                $json = $response->json();
                if (! $response->ok() || ! is_array($json)) {
                    // Retry once with verify=false if cURL 60 scenario
                    $body = $response->body();
                    if ($verifyCfg && str_contains((string) $body, 'cURL error 60')) {
                        $response = Http::timeout((int) ($cfg['timeout_seconds'] ?? 20))
                            ->withOptions(['verify' => false])
                            ->withHeaders([
                                'X-API-KEY' => $apiKey,
                                'Content-Type' => 'application/json',
                                'Accept' => 'application/json',
                            ])
                            ->post($endpoint, $payload);
                        $json = $response->json();
                        if (! $response->ok() || ! is_array($json)) {
                            return [
                                'ok' => false,
                                'error' => 'SMS provider error: '.$response->status().' '.$response->body(),
                            ];
                        }
                    } else {
                        return [
                            'ok' => false,
                            'error' => 'SMS provider error: '.$response->status().' '.$response->body(),
                        ];
                    }
                }
                // Normalize result to per-recipient structure
                $perPhone = [
                    (string) $phones[0] => [
                        'status' => strtolower((string) ($json['status'] ?? 'sent')) === 'failed' ? 'failed' : 'sent',
                        'provider_message_id' => (string) (data_get($json, 'data.id') ?? data_get($json, 'id') ?? ''),
                        'error' => null,
                    ],
                ];

                return [
                    'ok' => true,
                    'sent' => 1,
                    'per_phone' => $perPhone,
                ];
            }

            // Fallback: Bulk endpoint for multiple recipients: POST /api/{client_id}/sms/send
            $bulkEndpoint = $apiUrl.'/'.$clientId.'/sms/send';
            $response = $http->post($bulkEndpoint, [
                'recipients' => array_values($phones),
                'message' => $message,
                'sender_id' => $senderId,
            ]);

            $json = $response->json();
            if (! $response->ok() || ! is_array($json)) {
                $body = $response->body();
                if ($verifyCfg && str_contains((string) $body, 'cURL error 60')) {
                    $response = Http::timeout((int) ($cfg['timeout_seconds'] ?? 20))
                        ->withOptions(['verify' => false])
                        ->withHeaders([
                            'X-API-KEY' => $apiKey,
                            'Content-Type' => 'application/json',
                            'Accept' => 'application/json',
                        ])
                        ->post($bulkEndpoint, [
                            'recipients' => array_values($phones),
                            'message' => $message,
                            'sender_id' => $senderId,
                        ]);
                    $json = $response->json();
                    if (! $response->ok() || ! is_array($json)) {
                        return [
                            'ok' => false,
                            'error' => 'SMS provider error: '.$response->status().' '.$response->body(),
                        ];
                    }
                } else {
                    return [
                        'ok' => false,
                        'error' => 'SMS provider error: '.$response->status().' '.$response->body(),
                    ];
                }
            }

            $status = strtolower((string) ($json['status'] ?? ''));
            if (! in_array($status, ['success', 'ok'], true)) {
                return [
                    'ok' => false,
                    'error' => (string) ($json['message'] ?? 'SMS provider rejected request.'),
                ];
            }

            $perPhone = [];
            $results = is_array($json['results'] ?? null) ? $json['results'] : [];
            foreach ($results as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $recipient = (string) ($row['recipient'] ?? '');
                if ($recipient === '') {
                    continue;
                }
                $rowStatus = strtolower((string) ($row['status'] ?? 'sent'));
                $perPhone[$recipient] = [
                    'status' => $rowStatus === 'failed' ? 'failed' : 'sent',
                    'provider_message_id' => (string) ($row['message_id'] ?? ''),
                    'error' => $rowStatus === 'failed' ? (string) ($row['error'] ?? 'Failed at provider') : null,
                ];
            }

            // If provider omitted per-recipient detail, assume send accepted for all.
            foreach ($phones as $phone) {
                if (! isset($perPhone[$phone])) {
                    $perPhone[$phone] = ['status' => 'sent', 'provider_message_id' => '', 'error' => null];
                }
            }

            return [
                'ok' => true,
                'sent' => (int) ($json['sent'] ?? count($phones)),
                'per_phone' => $perPhone,
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'error' => 'SMS provider connection failed: '.$e->getMessage(),
            ];
        }
    }

    /**
     * @return array{ok:bool,balance?:float,units?:float,price_per_unit?:float,error?:string,cached?:bool}
     */
    private function africastalkingBalance(): array
    {
        $cfg = (array) config('bulksms.africastalking', []);
        $username = trim((string) ($cfg['username'] ?? ''));
        $apiKey = trim((string) ($cfg['api_key'] ?? ''));
        $apiUrl = rtrim((string) ($cfg['api_url'] ?? ''), '/');

        if ($username === '' || $apiKey === '' || $apiUrl === '') {
            return [
                'ok' => false,
                'error' => 'Africa\'s Talking is not configured (missing BULKSMS_AT_USERNAME / BULKSMS_AT_API_KEY).',
            ];
        }

        try {
            $verify = (bool) ($cfg['verify_ssl'] ?? true);
            $response = Http::timeout((int) ($cfg['timeout_seconds'] ?? 20))
                ->withOptions(['verify' => $verify])
                ->withHeaders([
                    'apiKey' => $apiKey,
                    'Accept' => 'application/json',
                ])
                ->get($apiUrl.'/user', ['username' => $username]);

            $json = $response->json();
            if ((! $response->ok() && $response->status() !== 201) || ! is_array($json)) {
                if ($response->status() === 429) {
                    return $this->providerBalanceFromCacheOrError('Provider rate limit (429). Showing last known balance.');
                }

                $body = (string) $response->body();
                if ($verify && str_contains($body, 'cURL error 60')) {
                    $response = Http::timeout((int) ($cfg['timeout_seconds'] ?? 20))
                        ->withOptions(['verify' => false])
                        ->withHeaders([
                            'apiKey' => $apiKey,
                            'Accept' => 'application/json',
                        ])
                        ->get($apiUrl.'/user', ['username' => $username]);
                    $json = $response->json();
                    if ((! $response->ok() && $response->status() !== 201) || ! is_array($json)) {
                        return [
                            'ok' => false,
                            'error' => $this->presentErrorForAgent('Provider balance error: '.$response->status().' '.$response->body()),
                        ];
                    }
                } else {
                    return [
                        'ok' => false,
                        'error' => $this->presentErrorForAgent('Provider balance error: '.$response->status().' '.$response->body()),
                    ];
                }
            }

            $balanceRaw = (string) (data_get($json, 'UserData.balance') ?? data_get($json, 'balance') ?? '');
            $balance = $this->parseCurrencyAmount($balanceRaw);
            if ($balance === null) {
                return ['ok' => false, 'error' => 'Africa\'s Talking balance response did not include a usable balance.'];
            }

            $price = $this->africasTalkingUnitCost();
            $units = $price > 0 ? round($balance / $price, 4) : null;
            $parsed = [
                'balance' => $balance,
                'units' => $units,
                'price_per_unit' => $price > 0 ? $price : null,
            ];
            $display = $this->applyProviderBalanceApiResponse($parsed);

            return $this->providerBalanceResultFromParsed($display);
        } catch (Throwable $e) {
            if (str_contains($e->getMessage(), 'cURL error 60')) {
                try {
                    $response = Http::timeout((int) ($cfg['timeout_seconds'] ?? 20))
                        ->withOptions(['verify' => false])
                        ->withHeaders([
                            'apiKey' => $apiKey,
                            'Accept' => 'application/json',
                        ])
                        ->get($apiUrl.'/user', ['username' => $username]);
                    $json = $response->json();
                    if ((! $response->ok() && $response->status() !== 201) || ! is_array($json)) {
                        return [
                            'ok' => false,
                            'error' => $this->presentErrorForAgent('Provider balance error: '.$response->status().' '.$response->body()),
                        ];
                    }
                    $balanceRaw = (string) (data_get($json, 'UserData.balance') ?? data_get($json, 'balance') ?? '');
                    $balance = $this->parseCurrencyAmount($balanceRaw);
                    if ($balance === null) {
                        return ['ok' => false, 'error' => 'Africa\'s Talking balance response did not include a usable balance.'];
                    }
                    $price = $this->africasTalkingUnitCost();
                    $units = $price > 0 ? round($balance / $price, 4) : null;
                    $parsed = [
                        'balance' => $balance,
                        'units' => $units,
                        'price_per_unit' => $price > 0 ? $price : null,
                    ];
                    $display = $this->applyProviderBalanceApiResponse($parsed);

                    return $this->providerBalanceResultFromParsed($display);
                } catch (Throwable $e2) {
                    return $this->providerBalanceFromCacheOrError('Provider balance connection failed: '.$e2->getMessage());
                }
            }

            return $this->providerBalanceFromCacheOrError('Provider balance connection failed: '.$e->getMessage());
        }
    }

    /**
     * @param  list<string>  $phones  Normalized digits (2547…)
     * @return array{ok: bool, error?: string, sent?: int, per_phone?: array<string, array{status:string,provider_message_id:string,error:?string}>}
     */
    /** @param list<string> $phones @return array{ok:bool,error?:string,sent?:int,per_phone?:array<string,array<string,mixed>>} */
    private function sendViaTwilio(string $message, array $phones): array
    {
        $sid = trim((string) config('bulksms.twilio.account_sid', ''));
        $token = trim((string) config('bulksms.twilio.auth_token', ''));
        $from = trim((string) config('bulksms.provider.sender_id', ''));
        if ($sid === '' || $token === '' || $from === '') return ['ok' => false, 'error' => 'Twilio is not configured for this company.'];
        $perPhone = [];
        foreach ($phones as $phone) {
            try {
                $payload = ['To' => $this->toInternationalPlus($phone), 'Body' => $message];
                if (str_starts_with(strtoupper($from), 'MG') && strlen($from) === 34) {
                    $payload['MessagingServiceSid'] = $from;
                } else {
                    $payload['From'] = $from;
                }
                $response = Http::timeout((int) config('bulksms.timeout_seconds', 20))
                    ->asForm()->withBasicAuth($sid, $token)
                    ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", $payload);
                $json = $response->json();
                $accepted = $response->successful() && is_array($json) && !empty($json['sid']);
                $perPhone[$phone] = $accepted
                    ? ['status' => 'sent', 'provider_message_id' => (string) $json['sid'], 'error' => null]
                    : ['status' => 'failed', 'provider_message_id' => '', 'error' => 'Twilio send failed: '.(string) (is_array($json) ? ($json['message'] ?? $response->body()) : $response->body())];
            } catch (Throwable $e) { $perPhone[$phone] = ['status' => 'failed', 'provider_message_id' => '', 'error' => 'Twilio connection failed: '.$e->getMessage()]; }
        }
        return ['ok' => true, 'sent' => count(array_filter($perPhone, fn ($row) => $row['status'] === 'sent')), 'per_phone' => $perPhone];
    }

    /** @param list<string> $phones @return array{ok:bool,error?:string,sent?:int,per_phone?:array<string,array<string,mixed>>} */
    private function sendViaInfobip(string $message, array $phones): array
    {
        $baseUrl = rtrim(trim((string) config('bulksms.infobip.base_url', '')), '/');
        $apiKey = trim((string) config('bulksms.infobip.api_key', ''));
        $sender = trim((string) config('bulksms.provider.sender_id', ''));
        if ($baseUrl === '' || $apiKey === '' || $sender === '') return ['ok' => false, 'error' => 'Infobip is not configured for this company.'];
        try {
            $response = Http::timeout((int) config('bulksms.timeout_seconds', 20))->withToken($apiKey, 'App')->acceptJson()->post($baseUrl.'/sms/3/messages', [
                'messages' => [['sender' => $sender, 'destinations' => array_map(fn (string $phone) => ['to' => $this->toInternationalDigits($phone)], $phones), 'content' => ['text' => $message]]],
            ]);
            $json = $response->json();
            if (!$response->successful() || !is_array($json)) return ['ok' => false, 'error' => 'Infobip send failed: '.$response->body()];
            $perPhone = [];
            foreach ((array) data_get($json, 'messages', []) as $row) {
                $to = preg_replace('/\D+/', '', (string) data_get($row, 'to', ''));
                $phone = collect($phones)->first(fn ($candidate) => $this->toInternationalDigits($candidate) === $to);
                if ($phone) {
                    $groupId = (int) data_get($row, 'status.groupId', 0);
                    $accepted = in_array($groupId, [0, 1, 3], true) && filled(data_get($row, 'messageId'));
                    $perPhone[$phone] = $accepted
                        ? ['status' => 'sent', 'provider_message_id' => (string) data_get($row, 'messageId'), 'error' => null]
                        : ['status' => 'failed', 'provider_message_id' => '', 'error' => (string) data_get($row, 'status.name', 'Infobip rejected the message.')];
                }
            }
            foreach ($phones as $phone) {
                $perPhone[$phone] ??= ['status' => 'failed', 'provider_message_id' => '', 'error' => (string) data_get($json, 'requestError.serviceException.text', 'Infobip did not return an acceptance result.')];
            }
            return ['ok' => true, 'sent' => count(array_filter($perPhone, fn ($row) => $row['status'] === 'sent')), 'per_phone' => $perPhone];
        } catch (Throwable $e) {
            return ['ok' => true, 'sent' => 0, 'per_phone' => array_fill_keys($phones, ['status' => 'failed', 'provider_message_id' => '', 'error' => 'Infobip connection failed: '.$e->getMessage()])];
        }
    }

    /** @param list<string> $phones @return array{ok:bool,error?:string,sent?:int,per_phone?:array<string,array<string,mixed>>} */
    private function sendViaVonage(string $message, array $phones): array
    {
        $apiKey = trim((string) config('bulksms.vonage.api_key', ''));
        $apiSecret = trim((string) config('bulksms.vonage.api_secret', ''));
        $sender = trim((string) config('bulksms.provider.sender_id', ''));
        if ($apiKey === '' || $apiSecret === '' || $sender === '') return ['ok' => false, 'error' => 'Vonage is not configured for this company.'];
        $perPhone = [];
        foreach ($phones as $phone) {
            try {
                $response = Http::timeout((int) config('bulksms.timeout_seconds', 20))->asForm()->post('https://rest.nexmo.com/sms/json', [
                    'api_key' => $apiKey, 'api_secret' => $apiSecret, 'from' => $sender, 'to' => $this->toInternationalDigits($phone), 'text' => $message,
                ]);
                $json = $response->json();
                $row = (array) data_get($json, 'messages.0', []);
                $accepted = $response->successful() && (string) ($row['status'] ?? '1') === '0';
                $perPhone[$phone] = $accepted
                    ? ['status' => 'sent', 'provider_message_id' => (string) ($row['message-id'] ?? ''), 'error' => null]
                    : ['status' => 'failed', 'provider_message_id' => '', 'error' => 'Vonage send failed: '.(string) ($row['error-text'] ?? $response->body())];
            } catch (Throwable $e) { $perPhone[$phone] = ['status' => 'failed', 'provider_message_id' => '', 'error' => 'Vonage connection failed: '.$e->getMessage()]; }
        }
        return ['ok' => true, 'sent' => count(array_filter($perPhone, fn ($row) => $row['status'] === 'sent')), 'per_phone' => $perPhone];
    }

    /** Advanta and Celcom use the same partnerID/apikey/shortcode bulk send contract. */
    private function sendViaKenyanPartnerGateway(string $message, array $phones): array
    {
        $driver = $this->smsDriver();
        $cfg = (array) config('bulksms.'.$driver, []);
        $partnerId = trim((string) ($cfg['partner_id'] ?? ''));
        $apiKey = trim((string) ($cfg['api_key'] ?? ''));
        $sender = trim((string) config('bulksms.provider.sender_id', ''));
        $apiUrl = rtrim((string) ($cfg['api_url'] ?? ($driver === 'advanta' ? 'https://quicksms.advantasms.com' : 'https://isms.celcomafrica.com')), '/');
        if ($partnerId === '' || $apiKey === '' || $sender === '') {
            return ['ok' => false, 'error' => $this->providerLabel().' needs a partner ID, API key and approved sender ID.'];
        }

        $perPhone = [];
        foreach (array_chunk($phones, 1000) as $chunk) {
            try {
                $response = Http::timeout((int) ($cfg['timeout_seconds'] ?? 20))->acceptJson()->post($apiUrl.'/api/services/sendsms/', [
                    'apikey' => $apiKey,
                    'partnerID' => $partnerId,
                    'message' => $message,
                    'shortcode' => $sender,
                    'mobile' => implode(',', $chunk),
                    'pass_type' => 'plain',
                ]);
                $json = $response->json();
                if (! $response->successful() || ! is_array($json)) {
                    foreach ($chunk as $phone) $perPhone[$phone] = ['status' => 'failed', 'provider_message_id' => '', 'error' => $this->providerLabel().' send failed: '.$response->body()];
                    continue;
                }
                $rows = (array) ($json['responses'] ?? []);
                if ($rows === [] && (int) ($json['response-code'] ?? 0) === 200) {
                    foreach ($chunk as $phone) $perPhone[$phone] = ['status' => 'sent', 'provider_message_id' => (string) ($json['messageid'] ?? ''), 'error' => null];
                    continue;
                }
                foreach ($rows as $row) {
                    if (! is_array($row)) continue;
                    $returned = $this->digitsOnly((string) ($row['mobile'] ?? ''));
                    $phone = collect($chunk)->first(fn (string $candidate) => $this->digitsOnly($candidate) === $returned);
                    if (! $phone) continue;
                    $accepted = (int) ($row['response-code'] ?? $row['respose-code'] ?? $row['statusCode'] ?? 0) === 200;
                    $perPhone[$phone] = [
                        'status' => $accepted ? 'sent' : 'failed',
                        'provider_message_id' => (string) ($row['messageid'] ?? ''),
                        'error' => $accepted ? null : (string) ($row['response-description'] ?? 'Provider rejected the message.'),
                    ];
                }
                foreach ($chunk as $phone) $perPhone[$phone] ??= ['status' => 'failed', 'provider_message_id' => '', 'error' => (string) ($json['response-description'] ?? 'Provider returned no recipient result.')];
            } catch (Throwable $e) {
                foreach ($chunk as $phone) $perPhone[$phone] = ['status' => 'failed', 'provider_message_id' => '', 'error' => $this->providerLabel().' connection failed: '.$e->getMessage()];
            }
        }
        $sent = count(array_filter($perPhone, fn ($row) => $row['status'] === 'sent'));
        return $sent > 0
            ? ['ok' => true, 'sent' => $sent, 'per_phone' => $perPhone, 'provider' => $driver]
            : ['ok' => false, 'error' => (string) (collect($perPhone)->pluck('error')->filter()->first() ?? $this->providerLabel().' did not accept any recipients.'), 'per_phone' => $perPhone, 'provider' => $driver];
    }

    private function toInternationalDigits(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (str_starts_with($digits, '0')) return '254'.substr($digits, 1);
        if (str_starts_with($digits, '7') || str_starts_with($digits, '1')) return '254'.$digits;
        return $digits;
    }

    private function sendViaAfricasTalking(string $message, array $phones): array
    {
        $cfg = (array) config('bulksms.africastalking', []);
        $username = trim((string) ($cfg['username'] ?? ''));
        $apiKey = trim((string) ($cfg['api_key'] ?? ''));
        $senderId = trim((string) ($cfg['sender_id'] ?? ''));
        $apiUrl = rtrim((string) ($cfg['api_url'] ?? ''), '/');

        if ($username === '' || $apiKey === '' || $senderId === '' || $apiUrl === '') {
            return [
                'ok' => false,
                'error' => 'Africa\'s Talking is not configured. Set BULKSMS_DRIVER=africastalking, BULKSMS_AT_USERNAME, BULKSMS_AT_API_KEY and BULKSMS_AT_SENDER_ID.',
            ];
        }

        $to = collect($phones)
            ->map(fn (string $phone) => $this->toInternationalPlus($phone))
            ->filter()
            ->values()
            ->all();

        if ($to === []) {
            return ['ok' => false, 'error' => 'No valid phone numbers for Africa\'s Talking.'];
        }

        try {
            $verify = (bool) ($cfg['verify_ssl'] ?? true);
            $endpoint = $apiUrl.'/messaging';
            $payload = [
                'username' => $username,
                'to' => implode(',', $to),
                'message' => $message,
                'from' => $senderId,
                'bulkSMSMode' => 1,
            ];

            $response = Http::timeout((int) ($cfg['timeout_seconds'] ?? 20))
                ->withOptions(['verify' => $verify])
                ->asForm()
                ->withHeaders([
                    'apiKey' => $apiKey,
                    'Accept' => 'application/json',
                ])
                ->post($endpoint, $payload);

            $json = $response->json();
            // AT returns HTTP 201 on success for messaging.
            $accepted = $response->ok() || $response->status() === 201;
            if (! $accepted || ! is_array($json)) {
                $body = (string) $response->body();
                if ($verify && str_contains($body, 'cURL error 60')) {
                    $response = Http::timeout((int) ($cfg['timeout_seconds'] ?? 20))
                        ->withOptions(['verify' => false])
                        ->asForm()
                        ->withHeaders([
                            'apiKey' => $apiKey,
                            'Accept' => 'application/json',
                        ])
                        ->post($endpoint, $payload);
                    $json = $response->json();
                    $accepted = $response->ok() || $response->status() === 201;
                    if (! $accepted || ! is_array($json)) {
                        return [
                            'ok' => false,
                            'error' => 'SMS provider error: '.$response->status().' '.$response->body(),
                        ];
                    }
                } else {
                    return [
                        'ok' => false,
                        'error' => 'SMS provider error: '.$response->status().' '.$response->body(),
                    ];
                }
            }

            $recipients = data_get($json, 'SMSMessageData.Recipients');
            if (! is_array($recipients) || $recipients === []) {
                $summary = (string) (data_get($json, 'SMSMessageData.Message') ?? '');
                if ($summary !== '' && stripos($summary, 'sent') !== false) {
                    $perPhone = [];
                    foreach ($phones as $phone) {
                        $perPhone[$phone] = ['status' => 'sent', 'provider_message_id' => '', 'error' => null];
                    }

                    return ['ok' => true, 'sent' => count($phones), 'per_phone' => $perPhone];
                }

                return [
                    'ok' => false,
                    'error' => $summary !== '' ? $summary : 'Africa\'s Talking rejected the send request.',
                ];
            }

            $byIntl = [];
            foreach ($recipients as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $number = $this->digitsOnly((string) ($row['number'] ?? ''));
                if ($number === '') {
                    continue;
                }
                $statusCode = (int) ($row['statusCode'] ?? 0);
                $statusText = strtolower((string) ($row['status'] ?? ''));
                $ok = ($statusCode >= 100 && $statusCode < 200)
                    || in_array($statusText, ['success', 'sent', 'queued', 'processed'], true);
                $byIntl[$number] = [
                    'status' => $ok ? 'sent' : 'failed',
                    'provider_message_id' => (string) ($row['messageId'] ?? ''),
                    'error' => $ok ? null : (string) ($row['status'] ?? 'Failed at provider'),
                    'cost' => $this->parseCurrencyAmount((string) ($row['cost'] ?? '')),
                ];
            }

            $perPhone = [];
            $sent = 0;
            foreach ($phones as $phone) {
                $digits = $this->digitsOnly($phone);
                $match = $byIntl[$digits] ?? null;
                if ($match === null) {
                    $perPhone[$phone] = ['status' => 'sent', 'provider_message_id' => '', 'error' => null];
                    $sent++;
                    continue;
                }
                $perPhone[$phone] = $match;
                if ($match['status'] === 'sent') {
                    $sent++;
                }
            }

            if ($sent === 0) {
                $firstError = collect($perPhone)->pluck('error')->filter()->first();

                return [
                    'ok' => false,
                    'error' => is_string($firstError) && $firstError !== ''
                        ? $firstError
                        : 'Africa\'s Talking did not accept any recipients.',
                    'per_phone' => $perPhone,
                ];
            }

            return [
                'ok' => true,
                'sent' => $sent,
                'per_phone' => $perPhone,
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'error' => 'SMS provider connection failed: '.$e->getMessage(),
            ];
        }
    }

    private function toInternationalPlus(string $phone): string
    {
        $digits = $this->digitsOnly($phone);
        if ($digits === '') {
            return '';
        }

        return '+'.$digits;
    }

    private function digitsOnly(string $value): string
    {
        return preg_replace('/\D+/', '', $value) ?? '';
    }

    private function parseCurrencyAmount(string $raw): ?float
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        if (is_numeric($raw)) {
            return round((float) $raw, 4);
        }
        // e.g. "KES 1,234.56"
        if (preg_match('/([0-9]+(?:[.,][0-9]+)?)/', str_replace(',', '', $raw), $m)) {
            return round((float) $m[1], 4);
        }

        return null;
    }

    private function normalizePhone(string $digits): ?string
    {
        // Kenya SMS format normalization -> 2547XXXXXXXX / 2541XXXXXXXX
        if (str_starts_with($digits, '0') && strlen($digits) === 10) {
            return '254'.substr($digits, 1);
        }
        if ((str_starts_with($digits, '7') || str_starts_with($digits, '1')) && strlen($digits) === 9) {
            return '254'.$digits;
        }
        if (str_starts_with($digits, '254') && strlen($digits) === 12) {
            return $digits;
        }

        return null;
    }

    public function topup(float $amount, ?string $reference, ?string $notes, ?int $workspaceUserId = null): void
    {
        $this->smsWorkspaceUserId = $this->workspaceOwnerId($workspaceUserId ?? Auth::id());
        $this->applyPortalProviderSettings($this->smsWorkspaceUserId);
        DB::transaction(function () use ($amount, $reference, $notes) {
            /** @var SmsWallet $wallet */
            $resolved = SmsWallet::forWorkspace($this->smsWorkspaceUserId);
            $wallet = SmsWallet::query()->whereKey($resolved->id)->lockForUpdate()->firstOrFail();
            $wallet->balance = round((float) $wallet->balance + $amount, 2);
            $wallet->save();

            $topup = SmsWalletTopup::create([
                'user_id' => Auth::id() ?? $this->smsWorkspaceUserId,
                'amount' => $amount,
                'reference' => $reference,
                'notes' => $notes,
            ]);

            SmsWalletTransaction::query()->create([
                'sms_wallet_id' => $wallet->id,
                'direction' => 'credit',
                'entry_type' => 'topup',
                'amount' => $amount,
                'reference' => $reference,
                'notes' => $notes ?: 'Wallet topup',
                'sms_wallet_topup_id' => $topup->id,
                'meta' => [
                    'currency' => $this->currency(),
                ],
                'created_by' => Auth::id() ?? $this->smsWorkspaceUserId,
            ]);
        });
    }

    /**
     * @return array{
     *   status:string,
     *   wallet_balance:float|null,
     *   expected_balance:float|null,
     *   difference:float|null
     * }
     */
    public function walletIntegritySnapshot(): array
    {
        if (! Schema::hasTable('sms_wallets') || ! Schema::hasTable('sms_wallet_transactions')) {
            return [
                'status' => 'unavailable',
                'wallet_balance' => null,
                'expected_balance' => null,
                'difference' => null,
            ];
        }

        $this->smsWorkspaceUserId = $this->workspaceOwnerId(Auth::id());
        $wallet = SmsWallet::forWorkspace($this->smsWorkspaceUserId);
        if (! $wallet) {
            return [
                'status' => 'unavailable',
                'wallet_balance' => null,
                'expected_balance' => null,
                'difference' => null,
            ];
        }

        $credits = (float) SmsWalletTransaction::query()
            ->where('sms_wallet_id', $wallet->id)
            ->where('direction', 'credit')
            ->sum('amount');
        $debits = (float) SmsWalletTransaction::query()
            ->where('sms_wallet_id', $wallet->id)
            ->where('direction', 'debit')
            ->sum('amount');

        $expected = round($credits - $debits, 2);
        $actual = round((float) $wallet->balance, 2);
        $diff = round($actual - $expected, 2);

        return [
            'status' => abs($diff) < 0.01 ? 'ok' : 'mismatch',
            'wallet_balance' => $actual,
            'expected_balance' => $expected,
            'difference' => $diff,
        ];
    }

    public function createSchedule(
        string $message,
        array $phones,
        \DateTimeInterface $when,
        ?int $templateId,
        ?int $userId,
        ?string $module = null
    ): SmsSchedule {
        return SmsSchedule::create([
            'user_id' => $userId,
            'sms_template_id' => $templateId,
            'module' => $module ? strtolower(trim($module)) : null,
            'body' => $message,
            'recipients' => $phones,
            'scheduled_at' => $when,
            'status' => 'pending',
        ]);
    }

    public function dispatchSchedule(SmsSchedule $schedule): bool
    {
        if ($schedule->status !== 'pending') {
            return false;
        }

        $schedule->update(['status' => 'processing']);

        try {
            $phones = is_array($schedule->recipients) ? $schedule->recipients : [];
            $result = $this->sendNow(
                $schedule->body,
                $phones,
                $schedule->user_id,
                $schedule->id,
                $schedule->module
            );

            if ($result['ok']) {
                $schedule->update([
                    'status' => 'sent',
                    'processed_at' => now(),
                    'failure_reason' => null,
                ]);

                return true;
            }

            $schedule->update([
                'status' => 'failed',
                'processed_at' => now(),
                'failure_reason' => $result['error'] ?? 'Send failed.',
            ]);
        } catch (Throwable $e) {
            $schedule->update([
                'status' => 'failed',
                'processed_at' => now(),
                'failure_reason' => $e->getMessage(),
            ]);
        }

        return false;
    }
}
