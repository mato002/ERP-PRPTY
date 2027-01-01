<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Concerns\AgentWorkspaceScope;
use Illuminate\Support\Facades\Schema;

class PmMaintenanceJob extends Model
{
    protected $table = 'pm_maintenance_jobs';

    protected $fillable = [
        'pm_maintenance_request_id',
        'pm_vendor_id',
        'quote_amount',
        'actual_amount',
        'scheduled_for',
        'labor_minutes',
        'materials_used',
        'completion_notes',
        'completion_checklist',
        'expense_borne_by',
        'repair_policy',
        'landlord_approved_at',
        'recoverable',
        'deduct_from_landlord',
        'landlord_deducted_amount',
        'landlord_deducted_at',
        'vendor_wht_rate',
        'vendor_wht_amount',
        'tenant_charge_invoice_id',
        'status',
        'notes',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'quote_amount' => 'decimal:2',
            'actual_amount' => 'decimal:2',
            'scheduled_for' => 'date',
            'completion_checklist' => 'array',
            'recoverable' => 'boolean',
            'deduct_from_landlord' => 'boolean',
            'landlord_deducted_amount' => 'decimal:2',
            'landlord_deducted_at' => 'datetime',
            'landlord_approved_at' => 'datetime',
            'vendor_wht_rate' => 'decimal:2',
            'vendor_wht_amount' => 'decimal:2',
            'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $job): void {
            if (! $job->getAttribute('expense_borne_by')) $job->setAttribute('expense_borne_by', 'landlord');
            if (! $job->isDirty('deduct_from_landlord')) {
                $job->setAttribute('deduct_from_landlord', $job->getAttribute('expense_borne_by') === 'landlord');
            }
        });
        static::addGlobalScope('agent_workspace', function (Builder $query) {
            $agentId = AgentWorkspaceScope::currentAgentUserId();
            if ($agentId === null) {
                return;
            }
            if (! Schema::hasColumn('properties', 'agent_user_id')) {
                $query->whereRaw('1 = 0');

                return;
            }

            $query->whereExists(function ($sub) use ($agentId) {
                $sub->selectRaw('1')
                    ->from('pm_maintenance_requests as r')
                    ->join('property_units as pu', 'pu.id', '=', 'r.property_unit_id')
                    ->join('properties as p', 'p.id', '=', 'pu.property_id')
                    ->whereColumn('r.id', 'pm_maintenance_jobs.pm_maintenance_request_id')
                    ->whereIn('p.agent_user_id', AgentWorkspaceScope::workspaceOwnerIds());
            });
        });
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(PmMaintenanceRequest::class, 'pm_maintenance_request_id');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(PmVendor::class, 'pm_vendor_id');
    }

    public function vendorBill(): HasOne
    {
        return $this->hasOne(PmEzenBill::class, 'pm_maintenance_job_id');
    }

    public function expenseRequisition(): HasOne
    {
        return $this->hasOne(PmPropertyExpenseRequisition::class, 'pm_maintenance_job_id');
    }

    public function tenantChargeInvoice(): BelongsTo
    {
        return $this->belongsTo(PmInvoice::class, 'tenant_charge_invoice_id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(PmMaintenanceJobFile::class, 'pm_maintenance_job_id');
    }
}
