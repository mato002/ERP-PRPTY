<?php

namespace App\Models;

use App\Models\Concerns\AgentWorkspaceScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class PmLandlordRemittanceRequest extends Model
{
    protected $table = 'pm_landlord_remittance_requests';

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACKNOWLEDGED = 'acknowledged';

    public const STATUS_PAID = 'paid';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'user_id',
        'amount',
        'destination',
        'destination_detail',
        'reference_note',
        'status',
        'processed_by_user_id',
        'acknowledged_at',
        'paid_at',
        'paid_reference',
        'receipt_path',
        'receipt_original_name',
        'ledger_entry_id',
        'agency_notes',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'acknowledged_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('agent_workspace', function (Builder $query): void {
            if (! AgentWorkspaceScope::shouldApply()) {
                return;
            }
            if (! Schema::hasColumn('properties', 'agent_user_id')) {
                $query->whereRaw('1 = 0');

                return;
            }

            $ownerIds = AgentWorkspaceScope::workspaceOwnerIds();
            $query->whereExists(function ($sub) use ($ownerIds): void {
                $sub->selectRaw('1')
                    ->from('property_landlord as pl')
                    ->join('properties as p', 'p.id', '=', 'pl.property_id')
                    ->whereColumn('pl.user_id', 'pm_landlord_remittance_requests.user_id')
                    ->whereIn('p.agent_user_id', $ownerIds);
            });
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by_user_id');
    }

    public function ledgerEntry(): BelongsTo
    {
        return $this->belongsTo(PmLandlordLedgerEntry::class, 'ledger_entry_id');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_ACKNOWLEDGED => 'Acknowledged',
            self::STATUS_PAID => 'Marked paid',
            self::STATUS_CANCELLED => 'Cancelled',
            default => 'Pending',
        };
    }
}
