<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Concerns\AgentWorkspaceScope;
use Illuminate\Support\Facades\Schema;

class PmVendor extends Model
{
    protected $table = 'pm_vendors';

    protected $fillable = [
        'name',
        'category',
        'phone',
        'email',
        'status',
        'rating',
        'agent_user_id',
        'registration_no',
        'bank_name',
        'bank_branch_code',
        'bank_account_name',
        'bank_account_number',
        'creditor_account',
        'default_property_id',
        'address',
        'tax_pin',
        'insurance_expires_at',
        'insurance_document_path',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'decimal:2',
            'insurance_expires_at' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (PmVendor $vendor): void {
            if (! Schema::hasColumn('pm_vendors', 'agent_user_id')) {
                return;
            }

            $ownerId = AgentWorkspaceScope::ownerIdForNewRecord();
            if ($ownerId <= 0) {
                return;
            }

            $stamped = (int) ($vendor->agent_user_id ?? 0);
            $actorId = (int) (auth()->id() ?? 0);
            if ($actorId > 0 && ($stamped === 0 || $stamped === $actorId)) {
                $vendor->agent_user_id = $ownerId;
            }
        });

        static::addGlobalScope('agent_workspace', function (Builder $query) {
            $agentId = AgentWorkspaceScope::currentAgentUserId();
            if ($agentId === null) {
                return;
            }

            $ownerIds = AgentWorkspaceScope::workspaceOwnerIds();
            $hasOwnerColumn = Schema::hasColumn('pm_vendors', 'agent_user_id');

            $query->where(function (Builder $vendorQuery) use ($agentId, $ownerIds, $hasOwnerColumn) {
                if ($hasOwnerColumn) {
                    $vendorQuery->whereIn('pm_vendors.agent_user_id', $ownerIds)
                        ->orWhere(function (Builder $legacy) use ($agentId, $ownerIds) {
                            $legacy->whereNull('pm_vendors.agent_user_id')
                                ->whereExists(function ($sub) use ($agentId, $ownerIds) {
                                    if (! Schema::hasColumn('properties', 'agent_user_id')) {
                                        $sub->selectRaw('1')->whereRaw('0 = 1');

                                        return;
                                    }
                                    $sub->selectRaw('1')
                                        ->from('pm_maintenance_jobs as j')
                                        ->join('pm_maintenance_requests as r', 'r.id', '=', 'j.pm_maintenance_request_id')
                                        ->join('property_units as pu', 'pu.id', '=', 'r.property_unit_id')
                                        ->join('properties as p', 'p.id', '=', 'pu.property_id')
                                        ->whereColumn('j.pm_vendor_id', 'pm_vendors.id')
                                        ->whereIn('p.agent_user_id', $ownerIds);
                                });
                        });
                } else {
                    $vendorQuery->whereExists(function ($sub) use ($agentId, $ownerIds) {
                        if (! Schema::hasColumn('properties', 'agent_user_id')) {
                            $sub->selectRaw('1')->whereRaw('0 = 1');

                            return;
                        }
                        $sub->selectRaw('1')
                            ->from('pm_maintenance_jobs as j')
                            ->join('pm_maintenance_requests as r', 'r.id', '=', 'j.pm_maintenance_request_id')
                            ->join('property_units as pu', 'pu.id', '=', 'r.property_unit_id')
                            ->join('properties as p', 'p.id', '=', 'pu.property_id')
                            ->whereColumn('j.pm_vendor_id', 'pm_vendors.id')
                            ->whereIn('p.agent_user_id', $ownerIds);
                    });
                }
            });
        });
    }

    public function maintenanceJobs(): HasMany
    {
        return $this->hasMany(PmMaintenanceJob::class, 'pm_vendor_id');
    }

    public function serviceAgreements(): HasMany
    {
        return $this->hasMany(PmVendorServiceAgreement::class, 'pm_vendor_id');
    }

    public function defaultProperty(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Property::class, 'default_property_id');
    }
}
