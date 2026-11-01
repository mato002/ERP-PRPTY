<?php

namespace App\Console\Commands;

use App\Models\PmCommunicationAutomationRule;
use App\Models\PmCommunicationAutomationRun;
use App\Models\PmInvoice;
use App\Models\PmLease;
use App\Models\PmMaintenanceRequest;
use App\Models\PmTenant;
use App\Models\Property;
use App\Models\User;
use App\Models\Concerns\AgentWorkspaceScope;
use App\Services\BulkSmsService;
use App\Services\Property\PropertyCommunicationService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class RunCommunicationAutomations extends Command
{
    protected $signature = 'communications:run-automations {--limit=200}';

    protected $description = 'Evaluate active property communication automation rules and queue matching messages.';

    public function handle(PropertyCommunicationService $communications): int
    {
        $queued = 0;
        $failed = 0;
        $rules = PmCommunicationAutomationRule::query()->withoutGlobalScopes()
            ->where('is_active', true)
            ->with('template')
            ->orderBy('id')
            ->limit(max(1, (int) $this->option('limit')))
            ->get();

        foreach ($rules as $rule) {
            try {
                if ($this->workspaceOwnerIds((int) $rule->created_by_user_id) === []) {
                    $rule->update(['is_active' => false]);
                    $this->warn('Rule #'.$rule->id.' paused because its workspace owner could not be resolved.');
                    continue;
                }
                foreach ($this->matches($rule) as $match) {
                    if ($this->queueMatch($rule, $match, $communications)) {
                        $queued++;
                    }
                }
                $rule->update(['last_run_at' => now()]);
            } catch (Throwable $exception) {
                $failed++;
                report($exception);
                $this->warn('Rule #'.$rule->id.' failed: '.$exception->getMessage());
            }
        }

        $this->info("Queued {$queued} message(s); {$failed} rule(s) failed.");

        return self::SUCCESS;
    }

    /** @return Collection<int, array{type:string,id:int,key:string,tenant:?PmTenant,property:?Property,body_vars:array<string,mixed>}> */
    private function matches(PmCommunicationAutomationRule $rule): Collection
    {
        $ownerIds = $this->workspaceOwnerIds((int) $rule->created_by_user_id);
        if ($ownerIds === []) return collect();
        if ($rule->trigger_key === 'lease_expiring') {
            $date = CarbonImmutable::today()->addDays((int) $rule->days_offset)->toDateString();

            return PmLease::query()->withoutGlobalScopes()->with(['pmTenant', 'units.property'])
                ->whereHas('units.property', fn ($query) => $query->whereIn('properties.agent_user_id', $ownerIds))
                ->where('status', 'active')->whereDate('end_date', $date)->limit(1000)->get()
                ->flatMap(fn (PmLease $lease) => $this->matchesForTenantOrLandlords($rule, $lease->pmTenant, $lease->units->first()?->property, 'lease', (int) $lease->id, $date, [
                    'lease_end_date' => optional($lease->end_date)->format('d M Y'),
                ]));
        }

        if ($rule->trigger_key === 'rent_overdue') {
            $date = CarbonImmutable::today()->subDays((int) $rule->days_offset)->toDateString();

            return PmInvoice::query()->withoutGlobalScopes()->with(['tenant', 'unit.property'])
                ->whereHas('unit.property', fn ($query) => $query->whereIn('properties.agent_user_id', $ownerIds))
                ->whereIn('status', ['sent', 'partial', 'overdue'])
                ->whereDate('due_date', $date)
                ->whereRaw('COALESCE(amount, 0) > COALESCE(amount_paid, 0)')
                ->limit(1000)->get()
                ->flatMap(fn (PmInvoice $invoice) => $this->matchesForTenantOrLandlords($rule, $invoice->tenant, $invoice->unit?->property, 'invoice', (int) $invoice->id, $date, [
                    'invoice_amount' => number_format(max(0, (float) $invoice->amount - (float) $invoice->amount_paid), 2),
                    'invoice_due_date' => optional($invoice->due_date)->format('d M Y'),
                ]));
        }

        if ($rule->trigger_key === 'maintenance_status') {
            $lastRun = $rule->last_run_at ?? now()->subMinutes(10);
            $desired = (string) data_get($rule->settings, 'maintenance_status', '');

            return PmMaintenanceRequest::query()->withoutGlobalScopes()->with(['tenant', 'unit.property', 'property'])
                ->where(function ($query) use ($ownerIds): void {
                    $query->whereHas('unit.property', fn ($property) => $property->whereIn('properties.agent_user_id', $ownerIds))
                        ->orWhereHas('property', fn ($property) => $property->whereIn('properties.agent_user_id', $ownerIds));
                })
                ->when($desired !== '', fn ($query) => $query->where('status', $desired))
                ->where('updated_at', '>', $lastRun)->where('updated_at', '<=', now())
                ->limit(1000)->get()
                ->flatMap(fn (PmMaintenanceRequest $request) => $this->matchesForTenantOrLandlords($rule, $request->tenant, $request->unit?->property ?? $request->property, 'maintenance', (int) $request->id, (string) $request->updated_at?->timestamp, [
                    'maintenance_status' => ucfirst(str_replace('_', ' ', (string) $request->status)),
                    'maintenance_description' => (string) $request->description,
                ]));
        }

        return collect();
    }

    /** @param array<string,mixed> $variables
     *  @return Collection<int, array{type:string,id:int,key:string,tenant:?PmTenant,property:?Property,body_vars:array<string,mixed>}> */
    private function matchesForTenantOrLandlords(PmCommunicationAutomationRule $rule, ?PmTenant $tenant, ?Property $property, string $subjectType, int $subjectId, string $occurrence, array $variables): Collection
    {
        $base = ['type' => $subjectType, 'id' => $subjectId, 'key' => $occurrence, 'tenant' => $tenant, 'property' => $property, 'body_vars' => $variables, 'user' => null];
        if ($rule->audience === 'tenant') {
            return $tenant ? collect([$base]) : collect();
        }
        if (! $property) {
            return collect();
        }

        return User::query()->where('property_portal_role', 'landlord')
            ->whereHas('landlordProperties', fn ($query) => $query->where('properties.id', $property->id))
            ->limit(100)
            ->get(['id', 'name', 'email'])
            ->map(function (User $user) use ($base): array {
                $base['type'] = 'landlord';
                $base['id'] = (int) $user->id;
                $base['tenant'] = null;
                $base['body_vars']['landlord_name'] = (string) $user->name;
                $base['user'] = $user;
                return $base;
            });
    }

    /** @param array<string,mixed> $match */
    private function queueMatch(PmCommunicationAutomationRule $rule, array $match, PropertyCommunicationService $communications): bool
    {
        try {
            $run = PmCommunicationAutomationRun::query()->create([
                'rule_id' => $rule->id,
                'subject_type' => $match['type'],
                'subject_id' => $match['id'],
                'occurrence_key' => (string) $match['key'],
                'status' => 'processing',
            ]);
        } catch (QueryException) {
            return false;
        }

        try {
            $tenant = $match['tenant'];
            $recipientType = $rule->audience;
            $recipientId = $rule->audience === 'tenant' ? (int) $tenant?->id : (int) ($match['user']?->id ?? 0);
            $address = $rule->audience === 'tenant'
                ? ($rule->channel === 'email' ? trim((string) $tenant?->email) : $this->phone((string) $tenant?->phone))
                : ($rule->channel === 'email' ? trim((string) ($match['user']?->email ?? '')) : $this->phone((string) ($match['user']?->landlordPortalProfile?->mpesa_phone ?? '')));
            if ($address === '') {
                $run->update(['status' => 'skipped', 'error' => 'Recipient has no address for the selected channel.']);
                return false;
            }

            $property = $match['property'];
            $vars = array_merge($match['body_vars'], [
                'tenant_name' => (string) ($tenant?->name ?? $match['user']?->name ?? ''),
                'property_name' => (string) ($property?->name ?? ''),
            ]);
            $template = $rule->template;
            $body = (string) ($template?->body ?: data_get($rule->settings, 'body', ''));
            foreach ($vars as $key => $value) {
                $body = str_replace('{{'.$key.'}}', (string) $value, $body);
            }
            if ($body === '') {
                $run->update(['status' => 'skipped', 'error' => 'The rule has no message body or template.']);
                return false;
            }

            $message = $communications->sendNow([
                'created_by_user_id' => $rule->created_by_user_id,
                'channel' => $rule->channel,
                'category' => 'general_notice',
                'purpose' => 'communication_automation',
                'subject' => $rule->channel === 'email' ? $rule->name : null,
                'body' => $body,
                'template_id' => $template?->id,
                'template_version' => $template?->template_version,
                'recipient_type' => $recipientType,
                'recipient_id' => $recipientId,
                'property_id' => $property?->id,
                'recipient_context_by_address' => [$address => ['type' => $recipientType, 'ids' => [$recipientId]]],
            ], [$address]);
            $recipient = $message->recipients->first();
            $deliveryStatus = match ($recipient?->status) {
                'sent', 'delivered' => 'sent',
                'failed' => 'failed',
                'cancelled' => 'skipped',
                default => 'queued',
            };
            $run->update([
                'message_id' => $message->id,
                'status' => $deliveryStatus,
                'error' => $recipient?->last_error ?: $recipient?->opt_out_reason,
            ]);

            return true;
        } catch (Throwable $exception) {
            $run->update(['status' => 'failed', 'error' => mb_substr($exception->getMessage(), 0, 4000)]);
            throw $exception;
        }
    }

    private function phone(string $value): string
    {
        return app(BulkSmsService::class)->normalizeRecipientList($value)[0] ?? '';
    }

    /** Resolve the owning agency even when a staff member created the rule. */
    private function workspaceOwnerIds(int $creatorId): array
    {
        if ($creatorId < 1) return [];
        $creator = User::query()->find($creatorId);
        if (! $creator) return [];
        $companyId = AgentWorkspaceScope::companyAgentIdForStaff($creator);
        return [$companyId > 0 ? $companyId : $creatorId];
    }
}
