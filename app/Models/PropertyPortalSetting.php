<?php

namespace App\Models;

use App\Services\Property\PropertyDashboardCache;
use App\Support\Property\PropertyWorkspaceBranding;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class PropertyPortalSetting extends Model
{
    protected $table = 'property_portal_settings';

    private const GLOBAL_SETTINGS_REQUEST_ATTRIBUTE = '__property_portal_global_settings_snapshot';

    protected $fillable = [
        'agent_user_id',
        'key',
        'value',
    ];

    public static function getValue(string $key, ?string $default = null): ?string
    {
        if (PropertyWorkspaceBranding::isBrandingKey($key) && Auth::check()) {
            $value = PropertyWorkspaceBranding::get($key, $default);
            if (in_array($key, ['company_logo_url', 'site_favicon_url'], true)) {
                $resolved = PropertyWorkspaceBranding::resolveAssetUrl($value);

                return $resolved !== '' ? $resolved : $default;
            }

            return $value;
        }

        return static::getGlobalValue($key, $default);
    }

    public static function getGlobalValue(string $key, ?string $default = null): ?string
    {
        $settings = static::globalSettingsSnapshot();

        return array_key_exists($key, $settings) ? ($settings[$key] ?? $default) : $default;
    }

    /** @return array<string, ?string> */
    public static function getGlobalValues(array $keys): array
    {
        $keys = array_values(array_unique(array_filter($keys, 'is_string')));
        if ($keys === []) {
            return [];
        }

        return array_intersect_key(static::globalSettingsSnapshot(), array_flip($keys));
    }

    /** @return array<string, ?string> */
    private static function globalSettingsSnapshot(): array
    {
        $request = request();
        // Request attributes are scoped to the current HTTP request, so this
        // remains safe under Octane and never leaks changed settings between requests.
        $requestScoped = ! app()->runningInConsole();
        if ($requestScoped && $request->attributes->has(self::GLOBAL_SETTINGS_REQUEST_ATTRIBUTE)) {
            return $request->attributes->get(self::GLOBAL_SETTINGS_REQUEST_ATTRIBUTE, []);
        }

        if (! Schema::hasTable('property_portal_settings')) {
            $settings = [];
        } else {
            $query = static::query()->select(['key', 'value']);
            if (Schema::hasColumn('property_portal_settings', 'agent_user_id')) {
                $query->whereNull('agent_user_id');
            }
            $settings = $query->pluck('value', 'key')->all();
        }

        if ($requestScoped) {
            $request->attributes->set(self::GLOBAL_SETTINGS_REQUEST_ATTRIBUTE, $settings);
        }

        return $settings;
    }

    public static function setValue(string $key, ?string $value): void
    {
        if (PropertyWorkspaceBranding::isBrandingKey($key)) {
            PropertyWorkspaceBranding::set($key, $value);
            PropertyDashboardCache::forgetAll();

            return;
        }

        static::setGlobalValue($key, $value);
    }

    public static function setGlobalValue(string $key, ?string $value): void
    {
        $attributes = ['key' => $key];
        if (Schema::hasColumn('property_portal_settings', 'agent_user_id')) {
            $attributes['agent_user_id'] = null;
        }

        static::query()->updateOrCreate($attributes, ['value' => $value]);
        $request = request();
        if (! app()->runningInConsole() && $request->attributes->has(self::GLOBAL_SETTINGS_REQUEST_ATTRIBUTE)) {
            $settings = $request->attributes->get(self::GLOBAL_SETTINGS_REQUEST_ATTRIBUTE, []);
            $settings[$key] = $value;
            $request->attributes->set(self::GLOBAL_SETTINGS_REQUEST_ATTRIBUTE, $settings);
        }
        PropertyDashboardCache::forgetAll();
    }

    public static function getWorkspaceValue(string $key, ?string $default = null, ?int $agentUserId = null): ?string
    {
        $ownerIds = \App\Models\Concerns\AgentWorkspaceScope::workspaceOwnerIds();
        $agentId = $agentUserId ?: ($ownerIds[0] ?? (Auth::id() ? (int) Auth::id() : null));
        if ($agentId && Schema::hasColumn('property_portal_settings', 'agent_user_id')) {
            $value = static::query()->where('agent_user_id', $agentId)->where('key', $key)->value('value');
            return $value !== null ? (string) $value : $default;
        }
        return static::getGlobalValue($key, $default);
    }

    public static function setWorkspaceValue(string $key, ?string $value): void
    {
        $ownerIds = \App\Models\Concerns\AgentWorkspaceScope::workspaceOwnerIds();
        $agentId = $ownerIds[0] ?? (Auth::id() ? (int) Auth::id() : null);
        if (! $agentId || ! Schema::hasColumn('property_portal_settings', 'agent_user_id')) {
            static::setGlobalValue($key, $value);
            return;
        }
        static::query()->updateOrCreate(
            ['agent_user_id' => (int) $agentId, 'key' => $key],
            ['value' => $value],
        );
        PropertyDashboardCache::forgetAll();
    }

    /**
     * Global env override for all scheduled property automation.
     * Null means "not set" — use database rules.
     */
    public static function workflowAutomationEnvOverride(): ?bool
    {
        $override = config('property.workflow_automation_enabled');
        if ($override === null || $override === '') {
            return null;
        }

        return filter_var($override, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Whether the legacy single checkbox (workflow_auto_reminders) is on.
     * Granular keys fall back to this when they have never been saved.
     *
     * @see config/property.php PROPERTY_WORKFLOW_AUTOMATION_ENABLED
     */
    public static function isWorkflowAutomationEnabled(): bool
    {
        $env = self::workflowAutomationEnvOverride();
        if ($env !== null) {
            return $env;
        }

        return static::getGlobalValue('workflow_auto_reminders', '0') === '1';
    }

    /**
     * True when any rent/water/reminder/penalty automation is enabled
     * (used for high-level "scheduler active" hints in the UI).
     */
    public static function isAnyScheduledPropertyAutomationOn(): bool
    {
        $env = self::workflowAutomationEnvOverride();
        if ($env !== null) {
            return $env;
        }

        if (static::getGlobalValue('workflow_auto_reminders', '0') === '1') {
            return true;
        }

        foreach ([
            'workflow_auto_rent_invoices',
            'workflow_auto_water_invoices',
            'workflow_auto_rent_reminders',
            'workflow_auto_water_penalties',
            'workflow_auto_rent_penalties',
            'workflow_auto_attached_utility_charges',
            'workflow_auto_invoice_delivery',
            'workflow_auto_payment_receipts',
            'workflow_auto_scheduled_dispatch',
            'workflow_auto_sms_retry',
            'workflow_auto_landlord_alerts',
        ] as $key) {
            $query = static::query()->where('key', $key)->where('value', '1');
            if (Schema::hasColumn('property_portal_settings', 'agent_user_id')) {
                $query->whereNull('agent_user_id');
            }
            if ($query->exists()) {
                return true;
            }
        }

        return false;
    }

    private static function granularAutomationEnabled(string $granularKey): bool
    {
        $env = self::workflowAutomationEnvOverride();
        if ($env === false) {
            return false;
        }

        $existsQuery = static::query()->where('key', $granularKey);
        if (Schema::hasColumn('property_portal_settings', 'agent_user_id')) {
            $existsQuery->whereNull('agent_user_id');
        }
        if ($existsQuery->exists()) {
            return static::getGlobalValue($granularKey, '0') === '1';
        }

        if ($env === true) {
            return true;
        }

        return static::getGlobalValue('workflow_auto_reminders', '0') === '1';
    }

    public static function isRentInvoiceAutomationEnabled(): bool
    {
        return self::granularAutomationEnabled('workflow_auto_rent_invoices');
    }

    public static function isWaterInvoiceAutomationEnabled(): bool
    {
        return self::granularAutomationEnabled('workflow_auto_water_invoices');
    }

    public static function isRentReminderAutomationEnabled(): bool
    {
        return self::granularAutomationEnabled('workflow_auto_rent_reminders');
    }

    public static function isWaterPenaltyAutomationEnabled(): bool
    {
        return self::granularAutomationEnabled('workflow_auto_water_penalties');
    }

    public static function isRentPenaltyAutomationEnabled(): bool
    {
        if (self::workflowAutomationEnvOverride() === false) {
            return false;
        }

        // Penalties are financially consequential, so legacy automation flags
        // must never turn them on implicitly.
        return self::getGlobalValue('workflow_auto_rent_penalties', '0') === '1';
    }

    public static function isAttachedUtilityChargeAutomationEnabled(): bool
    {
        return self::granularAutomationEnabled('workflow_auto_attached_utility_charges');
    }

    public static function isInvoiceDeliveryAutomationEnabled(): bool
    {
        return self::granularAutomationEnabled('workflow_auto_invoice_delivery');
    }

    public static function isScheduledDispatchAutomationEnabled(): bool
    {
        return self::granularAutomationEnabled('workflow_auto_scheduled_dispatch');
    }

    public static function isSmsRetryAutomationEnabled(): bool
    {
        return self::granularAutomationEnabled('workflow_auto_sms_retry');
    }

    public static function isLandlordAlertAutomationEnabled(): bool
    {
        return self::granularAutomationEnabled('workflow_auto_landlord_alerts');
    }

    public static function isPaymentReceiptAutomationEnabled(): bool
    {
        $env = self::workflowAutomationEnvOverride();
        if ($env === false) {
            return false;
        }

        $existsQuery = static::query()->where('key', 'workflow_auto_payment_receipts');
        if (Schema::hasColumn('property_portal_settings', 'agent_user_id')) {
            $existsQuery->whereNull('agent_user_id');
        }
        if ($existsQuery->exists()) {
            return static::getGlobalValue('workflow_auto_payment_receipts', '0') === '1';
        }

        // Default to the Payment settings toggle when the schedules switch has never been saved.
        return \App\Support\Property\MpesaIntegrationConfig::autoReceiptEnabled();
    }

    /**
     * Schedulers the operator can turn on or off from Communications → Schedules.
     *
     * @return list<array{key: string, group: string, label: string, command: string, when: string, sends: string, enabled: bool}>
     */
    public static function scheduledAutomationCatalog(): array
    {
        $rows = [
            ['key' => 'workflow_auto_rent_reminders', 'group' => 'Messages', 'label' => 'Rent reminders', 'command' => 'rent:send-reminders', 'when' => 'Daily 08:00', 'sends' => 'SMS and email by due-date stage (3 days before, 1 day before, due today, overdue).', 'enabled' => self::isRentReminderAutomationEnabled()],
            ['key' => 'workflow_auto_invoice_delivery', 'group' => 'Messages', 'label' => 'Invoice delivery', 'command' => 'invoices:deliver-pending', 'when' => 'Daily 08:30', 'sends' => 'Email and SMS for issued invoices that have not been delivered yet.', 'enabled' => self::isInvoiceDeliveryAutomationEnabled()],
            ['key' => 'workflow_auto_payment_receipts', 'group' => 'Messages', 'label' => 'Payment received feedback', 'command' => 'payments:dispatch-pending-receipts', 'when' => 'On payment; retry every 10 min only if not yet sent', 'sends' => 'Off means no payment text is sent, including bank and M-Pesa matches. While off, unsent receipts are held. When on, only a current-month payment whose amount is posted on the tenant account is texted. Earlier months are not texted.', 'enabled' => self::isPaymentReceiptAutomationEnabled()],
            ['key' => 'workflow_auto_scheduled_dispatch', 'group' => 'Messages', 'label' => 'Scheduled campaigns', 'command' => 'communications:dispatch-scheduled', 'when' => 'Every 5 minutes', 'sends' => 'Releases bulk SMS and email that were scheduled for a later time.', 'enabled' => self::isScheduledDispatchAutomationEnabled()],
            ['key' => 'workflow_auto_sms_retry', 'group' => 'Messages', 'label' => 'Failed SMS retry', 'command' => 'communications:retry-failed-sms', 'when' => 'Every 15 minutes', 'sends' => 'Retries SMS that failed because the wallet was empty or the provider was busy.', 'enabled' => self::isSmsRetryAutomationEnabled()],
            ['key' => 'workflow_auto_landlord_alerts', 'group' => 'Messages', 'label' => 'Landlord portal alerts', 'command' => 'landlord:send-portal-alerts', 'when' => 'Daily 07:00', 'sends' => 'Email and SMS digest to landlords who opted in.', 'enabled' => self::isLandlordAlertAutomationEnabled()],
            ['key' => 'workflow_auto_rent_invoices', 'group' => 'Billing', 'label' => 'Rent invoices', 'command' => 'rent:generate-invoices', 'when' => 'Daily 00:15', 'sends' => 'Creates the month’s rent invoices. Delivery is a separate switch.', 'enabled' => self::isRentInvoiceAutomationEnabled()],
            ['key' => 'workflow_auto_water_invoices', 'group' => 'Billing', 'label' => 'Water invoices', 'command' => 'water:generate-invoices', 'when' => 'Daily 00:25', 'sends' => 'Creates water invoices from readings.', 'enabled' => self::isWaterInvoiceAutomationEnabled()],
            ['key' => 'workflow_auto_attached_utility_charges', 'group' => 'Billing', 'label' => 'Attached charges', 'command' => 'utility:materialize-attached-charges', 'when' => 'Daily 00:22', 'sends' => 'Creates garbage, service charge, and similar monthly lines.', 'enabled' => self::isAttachedUtilityChargeAutomationEnabled()],
            ['key' => 'workflow_auto_water_penalties', 'group' => 'Billing', 'label' => 'Water penalties', 'command' => 'water:apply-penalties', 'when' => 'Daily 00:40', 'sends' => 'Adds penalties on overdue water balances.', 'enabled' => self::isWaterPenaltyAutomationEnabled()],
            ['key' => 'workflow_auto_rent_penalties', 'group' => 'Billing', 'label' => 'Rent penalties', 'command' => 'rent:apply-penalties', 'when' => 'Daily 00:42', 'sends' => 'Adds rule-based penalties to overdue rent invoices.', 'enabled' => self::isRentPenaltyAutomationEnabled()],
        ];

        return $rows;
    }

    /** @return list<string> */
    public static function scheduledAutomationKeys(): array
    {
        return array_column(self::scheduledAutomationCatalog(), 'key');
    }
}
