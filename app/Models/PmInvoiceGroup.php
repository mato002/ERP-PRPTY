<?php

namespace App\Models;

use App\Models\Concerns\AgentWorkspaceScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class PmInvoiceGroup extends Model
{
    protected $table = 'pm_invoice_groups';

    protected $fillable = [
        'pm_tenant_id', 'agent_user_id', 'group_no', 'billing_period', 'issue_date',
        'due_date', 'total_amount', 'share_token', 'created_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'due_date' => 'date',
            'total_amount' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('agent_workspace', function (Builder $query): void {
            AgentWorkspaceScope::applyByCreator($query, 'pm_invoice_groups', 'agent_user_id');
        });
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(PmInvoice::class, 'pm_invoice_group_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(PmTenant::class, 'pm_tenant_id');
    }

    public function ensureShareToken(): string
    {
        if (filled($this->share_token)) {
            return (string) $this->share_token;
        }
        $this->share_token = Str::random(48);
        $this->saveQuietly();
        return (string) $this->share_token;
    }
}
