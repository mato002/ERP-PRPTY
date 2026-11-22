<?php

namespace App\Console\Commands;

use App\Models\PmLease;
use App\Models\User;
use App\Services\Property\PropertyCommunicationService;
use Illuminate\Console\Command;

class SendLeaseExpiryAlertsCommand extends Command
{
    protected $signature = 'leases:send-expiry-alerts';
    protected $description = 'Email agency managers and tenants 90, 60, and 30 days before lease expiry.';

    public function handle(PropertyCommunicationService $communications): int
    {
        $sent = 0;
        foreach ([90, 60, 30] as $days) {
            $expiry = today()->addDays($days)->toDateString();
            PmLease::query()->with(['pmTenant', 'units.property'])
                ->where('status', PmLease::STATUS_ACTIVE)
                ->whereDate('end_date', $expiry)
                ->chunkById(100, function ($leases) use ($communications, $days, $expiry, &$sent): void {
                    foreach ($leases as $lease) {
                        $tenant = $lease->pmTenant;
                        $unitNames = $lease->units->map(fn ($unit) => trim(($unit->property?->name ?? '').' / '.$unit->label, ' /'))->implode(', ');
                        $propertyId = (int) ($lease->units->first()?->property_id ?? 0);
                        $ownerIds = $lease->units->pluck('property.agent_user_id')->filter()->map(fn ($id) => (int) $id)->unique()->values();

                        foreach ($ownerIds as $ownerId) {
                            $manager = User::query()->find($ownerId);
                            $email = strtolower(trim((string) ($manager?->email ?? '')));
                            if (! $manager || ! filter_var($email, FILTER_VALIDATE_EMAIL)) continue;
                            $message = $communications->sendNow([
                                'created_by_user_id' => $ownerId,
                                'channel' => 'email', 'category' => 'general_notice', 'purpose' => 'lease_expiry_manager_alert',
                                'idempotency_key' => "lease-expiry:{$lease->id}:{$days}:{$expiry}:manager:{$ownerId}",
                                'subject' => "Lease expiry in {$days} days: ".($tenant?->name ?? 'Tenant'),
                                'body' => "Lease #{$lease->id} for ".($tenant?->name ?? 'tenant')." at {$unitNames} expires {$expiry}. Current monthly rent: KES ".number_format((float) $lease->monthly_rent, 2).'. Please review renewal or termination and contact the tenant.',
                                'property_id' => $propertyId,
                            ], [$email]);
                            if ($message->recipients->contains(fn ($recipient) => $recipient->status === 'sent')) $sent++;
                        }

                        $tenantEmail = strtolower(trim((string) ($tenant?->email ?? '')));
                        if ($tenant && filter_var($tenantEmail, FILTER_VALIDATE_EMAIL)) {
                            $message = $communications->sendNow([
                                'created_by_user_id' => (int) ($ownerIds->first() ?? 0) ?: null,
                                'channel' => 'email', 'category' => 'general_notice', 'purpose' => 'lease_expiry_tenant_reminder',
                                'idempotency_key' => "lease-expiry:{$lease->id}:{$days}:{$expiry}:tenant:{$tenant->id}",
                                'subject' => "Your tenancy expires in {$days} days",
                                'body' => "Hello {$tenant->name}, your tenancy at {$unitNames} is due to end on {$expiry}. Please contact your property manager to discuss renewal or move-out arrangements.",
                                'property_id' => $propertyId,
                                'recipient_context_by_address' => [$tenantEmail => ['type' => 'tenant', 'ids' => [(int) $tenant->id]]],
                            ], [$tenantEmail]);
                            if ($message->recipients->contains(fn ($recipient) => $recipient->status === 'sent')) $sent++;
                        }
                    }
                });
        }

        $this->info("Lease expiry emails sent: {$sent}");
        return self::SUCCESS;
    }
}
