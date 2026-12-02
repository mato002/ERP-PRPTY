<?php

namespace App\Models;

use App\Models\Concerns\AgentWorkspaceScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class PmLease extends Model
{
    protected $table = 'pm_leases';

    public const STATUS_DRAFT = 'draft';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_TERMINATED = 'terminated';

    protected $fillable = [
        'pm_tenant_id',
        'start_date',
        'rent_due_day',
        'penalty_grace_days',
        'end_date',
        'monthly_rent',
        'deposit_amount',
        'utility_expense_type',
        'utility_expense_amount',
        'utility_expenses',
        'additional_deposits',
        'opening_arrears',
        'opening_arrears_manual_total',
        'opening_arrears_as_of_date',
        'opening_arrears_note',
        'status',
        'lease_variation_type',
        'lease_period_days',
        'days_to_expire',
        'escalation_review_start',
        'escalation_rate_percent',
        'max_occupants',
        'max_adults',
        'max_children',
        'guarantor_name',
        'guarantor_phone',
        'witness_name',
        'witness_phone',
        'terms_summary',
        'transfer_from_lease_id',
        'transfer_to_lease_id',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'rent_due_day' => 'integer',
            'penalty_grace_days' => 'integer',
            'end_date' => 'date',
            'monthly_rent' => 'decimal:2',
            'deposit_amount' => 'decimal:2',
            'utility_expense_amount' => 'decimal:2',
            'utility_expenses' => 'array',
            'additional_deposits' => 'array',
            'opening_arrears' => 'array',
            'opening_arrears_manual_total' => 'decimal:2',
            'opening_arrears_as_of_date' => 'date',
            'escalation_review_start' => 'date',
            'lease_period_days' => 'integer',
            'days_to_expire' => 'integer',
            'escalation_rate_percent' => 'decimal:2',
            'max_occupants' => 'integer',
            'max_adults' => 'integer',
            'max_children' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('agent_workspace', function (Builder $query) {
            $ownerIds = AgentWorkspaceScope::workspaceOwnerIds();
            if ($ownerIds === []) {
                return;
            }
            if (! Schema::hasColumn('properties', 'agent_user_id')) {
                $query->whereRaw('1 = 0');

                return;
            }

            $query->whereExists(function ($sub) use ($ownerIds) {
                $sub->selectRaw('1')
                    ->from('pm_lease_unit as lu')
                    ->join('property_units as pu', 'pu.id', '=', 'lu.property_unit_id')
                    ->join('properties as p', 'p.id', '=', 'pu.property_id')
                    ->whereColumn('lu.pm_lease_id', 'pm_leases.id')
                    ->whereIn('p.agent_user_id', $ownerIds);
            });
        });
    }

    public function pmTenant(): BelongsTo
    {
        return $this->belongsTo(PmTenant::class, 'pm_tenant_id');
    }

    public function transferSource(): BelongsTo
    {
        return $this->belongsTo(self::class, 'transfer_from_lease_id');
    }

    public function transferSuccessor(): BelongsTo
    {
        return $this->belongsTo(self::class, 'transfer_to_lease_id');
    }

    public function units(): BelongsToMany
    {
        return $this->belongsToMany(PropertyUnit::class, 'pm_lease_unit', 'pm_lease_id', 'property_unit_id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(PmInvoice::class, 'pm_lease_id');
    }

    public function depositLines(): HasMany
    {
        return $this->hasMany(LeaseDepositLine::class, 'pm_lease_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(PmLeaseDocument::class, 'pm_lease_id')->latest('id');
    }

    public function carryForwardLines(): HasMany
    {
        return $this->hasMany(PmLeaseCarryForwardLine::class, 'pm_lease_id');
    }

    public function rentTerms(): HasMany
    {
        return $this->hasMany(PmLeaseRentTerm::class, 'pm_lease_id')->orderBy('effective_from')->orderBy('id');
    }

    public function amendments(): HasMany
    {
        return $this->hasMany(PmLeaseAmendment::class, 'pm_lease_id')->orderByDesc('effective_date')->orderByDesc('id');
    }

    public function parties(): HasMany
    {
        return $this->hasMany(PmLeaseParty::class, 'pm_lease_id');
    }

    public function moveoutCases(): HasMany
    {
        return $this->hasMany(PmTenantMoveoutCase::class, 'pm_lease_id');
    }

    public function depositDeductions(): HasMany
    {
        return $this->hasMany(PmLeaseDepositDeduction::class, 'pm_lease_id');
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }
}
