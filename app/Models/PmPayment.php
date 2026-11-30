<?php

namespace App\Models;

use App\Models\Concerns\AgentWorkspaceScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class PmPayment extends Model
{
    protected $table = 'pm_payments';

    public const STATUS_PENDING = 'pending';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';
    public const REVERSAL_STATUS_PENDING = 'pending';
    public const REVERSAL_STATUS_APPROVED = 'approved';
    public const REVERSAL_STATUS_REJECTED = 'rejected';
    public const REVERSAL_STATUS_REVERSED = 'reversed';

    protected $fillable = [
        'pm_tenant_id',
        'agent_user_id',
        'channel',
        'amount',
        'currency',
        'external_ref',
        'paid_at',
        'status',
        'reversal_status',
        'reversal_reason',
        'reversal_requested_by',
        'reversal_requested_at',
        'reversal_approved_by',
        'reversal_approved_at',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'reversal_requested_at' => 'datetime',
            'reversal_approved_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (PmPayment $payment): void {
            $tenantOwnerId = Schema::hasColumn('pm_tenants', 'agent_user_id')
                ? (int) PmTenant::withoutGlobalScopes()->whereKey($payment->pm_tenant_id)->value('agent_user_id')
                : 0;
            if (Schema::hasColumn('pm_payments', 'currency') && trim((string) $payment->currency) === '') {
                $payment->currency = \App\Support\Property\OperatingRegion::currencyForAgentId(
                    $tenantOwnerId ?: AgentWorkspaceScope::ownerIdForNewRecord() ?: null
                );
            } elseif (Schema::hasColumn('pm_payments', 'currency')) {
                $expectedCurrency = \App\Support\Property\OperatingRegion::currencyForAgentId(
                    $tenantOwnerId ?: AgentWorkspaceScope::ownerIdForNewRecord() ?: null
                );
                if (strtoupper((string) $payment->currency) !== $expectedCurrency) {
                    throw new \DomainException('The payment currency must match this workspace operating country.');
                }
            }
            if (! Schema::hasColumn('pm_payments', 'agent_user_id') || (int) ($payment->agent_user_id ?? 0) > 0) {
                return;
            }

            $fallbackOwnerId = AgentWorkspaceScope::ownerIdForNewRecord();
            $payment->agent_user_id = $tenantOwnerId > 0
                ? $tenantOwnerId
                : ($fallbackOwnerId > 0 ? $fallbackOwnerId : null);
        });

        static::updating(function (PmPayment $payment): void {
            if ($payment->isDirty('currency')) {
                throw new \DomainException('Payment currency is immutable after creation.');
            }
        });

        static::updating(function (PmPayment $payment): void {
            if ($payment->isDirty('paid_at')) {
                PmFinanceAuditLog::record('payment_date_changed', 'pm_payment', (int) $payment->id, [
                    'pm_tenant_id' => (int) $payment->pm_tenant_id,
                    'actor_user_id' => auth()->id(),
                    'summary' => 'Payment date changed for payment #'.$payment->id,
                    'payload' => [
                        'old_paid_at' => $payment->getOriginal('paid_at'),
                        'new_paid_at' => $payment->paid_at?->toDateTimeString(),
                    ],
                ]);
            }
        });

        static::created(function (PmPayment $payment): void {
            $actor = auth()->user();
            $meta = (array) ($payment->meta ?? []);
            if ($actor && empty($meta['recorded_by_user_id'])) {
                $meta['recorded_by_user_id'] = (int) $actor->id;
                $meta['recorded_by_name'] = (string) $actor->name;
                $meta['recorded_by_status'] = 'captured';
                $payment->forceFill(['meta' => $meta])->saveQuietly();
            } elseif (empty($meta['recorded_by_user_id']) && empty($meta['recorded_by_name'])) {
                $meta['recorded_by_status'] ??= 'unattributed';
                $payment->forceFill(['meta' => $meta])->saveQuietly();
            }
            $paidDate = $payment->paid_at?->toDateString();
            $createdDate = $payment->created_at?->toDateString();
            if (! $paidDate || ! $createdDate || $paidDate === $createdDate) {
                return;
            }

            PmFinanceAuditLog::record('payment_date_backdated_on_create', 'pm_payment', (int) $payment->id, [
                'pm_tenant_id' => (int) $payment->pm_tenant_id,
                'actor_user_id' => auth()->id(),
                'summary' => 'Payment recorded with a different payment date for payment #'.$payment->id,
                'payload' => [
                    'paid_at' => $payment->paid_at?->toDateTimeString(),
                    'created_at' => $payment->created_at?->toDateTimeString(),
                ],
            ]);
        });

        static::addGlobalScope('agent_workspace', function (Builder $query) {
            $agentId = AgentWorkspaceScope::currentAgentUserId();
            if ($agentId === null) {
                return;
            }
            if (! Schema::hasColumn('pm_payments', 'agent_user_id')) {
                $query->whereRaw('1 = 0');

                return;
            }

            $ownerIds = AgentWorkspaceScope::workspaceOwnerIds();
            $query->where(function (Builder $visible) use ($ownerIds): void {
                $visible->whereIn('pm_payments.agent_user_id', $ownerIds)
                    ->orWhere(function (Builder $legacy) use ($ownerIds): void {
                        $legacy->whereNull('pm_payments.agent_user_id')
                            ->whereExists(function ($sub) use ($ownerIds): void {
                                $sub->selectRaw('1')
                                    ->from('pm_tenants as t')
                                    ->whereColumn('t.id', 'pm_payments.pm_tenant_id')
                                    ->whereIn('t.agent_user_id', $ownerIds);
                            });
                    });
            });
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(PmTenant::class, 'pm_tenant_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PmPaymentAllocation::class, 'pm_payment_id');
    }

    /**
     * Linked invoices allow reports to roll up from payment -> unit -> property.
     */
    public function invoices(): BelongsToMany
    {
        return $this->belongsToMany(
            PmInvoice::class,
            'pm_payment_allocations',
            'pm_payment_id',
            'pm_invoice_id'
        )->withPivot('amount')->withTimestamps();
    }
}
