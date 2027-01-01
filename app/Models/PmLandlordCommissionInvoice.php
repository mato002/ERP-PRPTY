<?php

namespace App\Models;

use App\Models\Concerns\AgentWorkspaceScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class PmLandlordCommissionInvoice extends Model
{
    protected $table = 'pm_landlord_commission_invoices';

    protected $fillable = ['agent_user_id', 'landlord_id', 'property_id', 'payout_item_id', 'source_key', 'collection_mode', 'period_month', 'invoice_no', 'issue_date', 'commission_amount', 'vat_rate', 'vat_amount', 'total_amount', 'currency', 'status', 'etims_error'];

    protected function casts(): array
    {
        return ['issue_date' => 'date', 'commission_amount' => 'decimal:2', 'vat_rate' => 'decimal:4', 'vat_amount' => 'decimal:2', 'total_amount' => 'decimal:2'];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('agent_workspace', function (Builder $query): void {
            if (AgentWorkspaceScope::shouldApply()) AgentWorkspaceScope::whereWorkspaceOwner($query, 'pm_landlord_commission_invoices.agent_user_id');
        });
    }

    public function landlord(): BelongsTo { return $this->belongsTo(User::class, 'landlord_id'); }
    public function property(): BelongsTo { return $this->belongsTo(Property::class); }
    public function payoutItem(): BelongsTo { return $this->belongsTo(PmLandlordPayoutItem::class, 'payout_item_id'); }
}
