<?php

namespace App\Support\Property;

use App\Models\PropertyPortalSetting;

/**
 * Resolves M-Pesa Daraja credentials from portal settings first, then .env.
 */
final class MpesaIntegrationConfig
{
    /** @var array<string, mixed>|null */
    private static array $resolved = [];

    /**
     * @return array<string, mixed>
     */
    public static function resolve(?int $agentUserId = null): array
    {
        $agentUserId ??= \App\Models\Concerns\AgentWorkspaceScope::currentAgentUserId();
        $cacheKey = (string) ($agentUserId ?? 0);
        if (isset(self::$resolved[$cacheKey])) return self::$resolved[$cacheKey];

        $env = (array) config('services.mpesa', []);
        $shortcode = self::pick('mpesa_shortcode', (string) ($env['stk_shortcode'] ?? $env['shortcode'] ?? ''), $agentUserId);
        $callback = self::pick('mpesa_callback_url', (string) ($env['stk_callback_url'] ?? ''), $agentUserId);
        if ($callback === '') {
            $callback = url('/webhooks/mpesa/stk-callback');
        }

        $b2cResult = self::pick('mpesa_b2c_result_url', (string) ($env['b2c_result_url'] ?? ''), $agentUserId);
        if ($b2cResult === '') {
            $b2cResult = url('/webhooks/mpesa/b2c-result');
        }
        $b2cTimeout = self::pick('mpesa_b2c_timeout_url', (string) ($env['b2c_timeout_url'] ?? ''), $agentUserId);
        if ($b2cTimeout === '') {
            $b2cTimeout = $b2cResult;
        }

        self::$resolved[$cacheKey] = array_merge($env, [
            'consumer_key' => self::pick('mpesa_consumer_key', (string) ($env['consumer_key'] ?? ''), $agentUserId),
            'consumer_secret' => self::pick('mpesa_consumer_secret', (string) ($env['consumer_secret'] ?? ''), $agentUserId),
            'passkey' => self::pick('mpesa_passkey', (string) ($env['passkey'] ?? ''), $agentUserId),
            'shortcode' => $shortcode !== '' ? $shortcode : (string) ($env['shortcode'] ?? ''),
            'stk_shortcode' => $shortcode !== '' ? $shortcode : (string) ($env['stk_shortcode'] ?? $env['shortcode'] ?? ''),
            'stk_callback_url' => $callback,
            'b2c_shortcode' => self::pick('mpesa_b2c_shortcode', (string) ($env['b2c_shortcode'] ?? $shortcode), $agentUserId),
            'b2c_initiator_name' => self::pick('mpesa_b2c_initiator_name', (string) ($env['b2c_initiator_name'] ?? ''), $agentUserId),
            'b2c_security_credential' => self::pick('mpesa_b2c_security_credential', (string) ($env['b2c_security_credential'] ?? ''), $agentUserId),
            'b2c_result_url' => $b2cResult,
            'b2c_timeout_url' => $b2cTimeout,
            'c2b_shortcode' => self::pick('mpesa_c2b_shortcode', (string) ($env['c2b_shortcode'] ?? $shortcode), $agentUserId),
            'c2b_validation_url' => self::pick('mpesa_c2b_validation_url', (string) ($env['c2b_validation_url'] ?? ''), $agentUserId),
            'c2b_confirmation_url' => self::pick('mpesa_c2b_confirmation_url', (string) ($env['c2b_confirmation_url'] ?? ''), $agentUserId),
            'auto_receipt_enabled' => self::portalFlag('payment_auto_receipt_enabled', true, $agentUserId),
            'auto_receipt_channel' => self::pick('payment_auto_receipt_channel', 'sms', $agentUserId) ?: 'sms',
        ]);

        return self::$resolved[$cacheKey];
    }

    public static function forget(?int $agentUserId = null): void
    {
        if ($agentUserId === null) self::$resolved = []; else unset(self::$resolved[(string) $agentUserId]);
    }

    public static function autoReceiptEnabled(): bool
    {
        return (bool) (self::resolve()['auto_receipt_enabled'] ?? true);
    }

    public static function autoReceiptChannel(): string
    {
        $channel = strtolower(trim((string) (self::resolve()['auto_receipt_channel'] ?? 'sms')));

        return in_array($channel, ['sms', 'email', 'both'], true) ? $channel : 'sms';
    }

    public static function hasStoredSecret(string $portalKey): bool
    {
        return trim((string) PropertyPortalSetting::getGlobalValue($portalKey, '')) !== '';
    }

    private static function pick(string $portalKey, string $fallback, ?int $agentUserId = null): string
    {
        $portal = trim((string) PropertyPortalSetting::getWorkspaceValue($portalKey, '', $agentUserId));
        if ($portal === '') $portal = trim((string) PropertyPortalSetting::getGlobalValue($portalKey, ''));
        if (in_array($portalKey, ['mpesa_consumer_secret', 'mpesa_passkey', 'mpesa_b2c_security_credential'], true) && $portal !== '') {
            try { $portal = decrypt($portal); } catch (\Throwable) { /* legacy plaintext value */ }
        }

        return $portal !== '' ? $portal : trim($fallback);
    }

    private static function portalFlag(string $key, bool $default, ?int $agentUserId = null): bool
    {
        $value = PropertyPortalSetting::getWorkspaceValue($key, null, $agentUserId) ?? PropertyPortalSetting::getGlobalValue($key);
        if ($value === null || $value === '') {
            return $default;
        }

        return $value === '1' || strtolower((string) $value) === 'true';
    }
}
