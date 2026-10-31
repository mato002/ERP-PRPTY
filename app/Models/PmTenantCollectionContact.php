<?php

namespace App\Models;

use App\Models\Concerns\AgentWorkspaceScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PmTenantCollectionContact extends Model
{
    protected $table = 'pm_tenant_collection_contacts';

    protected $fillable = [
        'pm_tenant_id',
        'created_by_user_id',
        'contact_method',
        'outcome',
        'contacted_at',
        'promised_payment_date',
        'promised_amount',
        'promise_paid_amount',
        'promise_status',
        'promise_status_updated_at',
        'follow_up_at',
        'follow_up_completed_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'contacted_at' => 'datetime',
            'promised_payment_date' => 'date',
            'promised_amount' => 'decimal:2',
            'promise_paid_amount' => 'decimal:2',
            'promise_status_updated_at' => 'datetime',
            'follow_up_at' => 'date',
            'follow_up_completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('agent_workspace', function (Builder $query): void {
            AgentWorkspaceScope::applyByTenant($query, 'pm_tenant_collection_contacts');
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(PmTenant::class, 'pm_tenant_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
