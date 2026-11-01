<?php

namespace App\Services\Property;

use App\Models\PmMessageLog;
use App\Models\PmPortalAction;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

class LoginActivityLogger
{
    /**
     * @param array<string,mixed> $context
     */
    public function log(?int $userId, string $status, string $subject, ?string $email = null, array $context = []): void
    {
        if (! Schema::hasTable('pm_message_logs')) {
            return;
        }

        try {
            $pairs = [];
            foreach ($context as $k => $v) {
                if ($v === null || $v === '') {
                    continue;
                }
                $pairs[] = $k.': '.(is_scalar($v) ? (string) $v : json_encode($v));
            }
            if ($email) {
                array_unshift($pairs, 'email: '.$email);
            }

            PmMessageLog::query()->create([
                'user_id' => $userId,
                'channel' => 'system',
                'to_address' => $email ?: null,
                'subject' => '[LOGIN] '.$subject,
                'body' => $pairs === [] ? $subject : implode(' | ', $pairs),
                'delivery_status' => $status,
                'delivery_error' => null,
                'sent_at' => now(),
            ]);
        } catch (\Throwable) {
            // Do not block auth flow if logging fails.
        }

        // Keep authentication events in the super-admin audit trail as well as
        // the historical message log, so sign-ins are visible alongside other
        // portal actions. Never let audit storage interrupt authentication.
        if ($userId && Schema::hasTable('pm_portal_actions')) {
            try {
                $normalizedSubject = strtolower($subject);
                $actionKey = match (true) {
                    str_contains($normalizedSubject, 'logout') => 'auth.logout',
                    str_contains($normalizedSubject, 'mfa') && (str_contains($normalizedSubject, 'verified') || str_contains($normalizedSubject, 're-verified')) => 'auth.mfa.verified',
                    str_contains($normalizedSubject, 'mfa') && (str_contains($normalizedSubject, 'failed') || str_contains($normalizedSubject, 'invalid')) => 'auth.mfa.failed',
                    str_contains($normalizedSubject, 'mfa') || $status === 'pending' => 'auth.login.mfa_pending',
                    $status === 'failed' => str_contains($normalizedSubject, 'blocked') ? 'auth.login.blocked' : 'auth.login.failed',
                    str_contains($normalizedSubject, 'login successful') => 'auth.login.success',
                    default => 'auth.login.activity',
                };
                $user = User::query()->find($userId);
                $portalRole = ! $user ? (string) ($context['portal'] ?? 'agent')
                    : (($user->is_super_admin ?? false) ? 'super_admin' : (string) ($user->property_portal_role ?: 'agent'));
                if (! in_array($portalRole, ['super_admin', 'agent', 'landlord', 'tenant'], true)) $portalRole = 'agent';
                PmPortalAction::query()->create([
                    'user_id' => $userId,
                    'portal_role' => $portalRole,
                    'action_key' => $actionKey,
                    'notes' => $subject.($email ? ' · '.$email : ''),
                    'context' => $context,
                ]);
            } catch (\Throwable) {
                // Authentication must remain available even if audit storage fails.
            }
        }
    }
}

