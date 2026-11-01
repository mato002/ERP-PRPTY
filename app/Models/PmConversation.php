<?php

namespace App\Models;

use App\Models\Concerns\AgentWorkspaceScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class PmConversation extends Model
{
    protected $table = 'pm_conversations';

    protected $fillable = [
        'topic',
        'category',
        'status',
        'priority',
        'pm_tenant_id',
        'contact_type',
        'contact_id',
        'contact_name',
        'contact_address',
        'property_id',
        'assigned_to_user_id',
        'last_message_at',
        'last_inbound_at',
        'first_response_at',
    ];

    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
            'last_inbound_at' => 'datetime',
            'first_response_at' => 'datetime',
        ];
    }

    /**
     * Agents see conversations that are either about a tenant in their
     * workspace, or that have been explicitly assigned to them. Super
     * admins see everything.
     */
    protected static function booted(): void
    {
        static::addGlobalScope('agent_workspace', function (Builder $query) {
            if (! AgentWorkspaceScope::shouldApply()) {
                return;
            }

            $staffId = (int) Auth::id();
            $agentId = AgentWorkspaceScope::currentAgentUserId() ?? $staffId;
            $ownerIds = AgentWorkspaceScope::workspaceOwnerIds() ?: [$agentId];
            $hasTenantAgent = Schema::hasColumn('pm_tenants', 'agent_user_id');

            $query->where(function (Builder $scope) use ($staffId, $agentId, $hasTenantAgent) {
                $scope->where('pm_conversations.assigned_to_user_id', $staffId);

                if ($hasTenantAgent) {
                    $scope->orWhereExists(function ($t) use ($agentId) {
                        $t->selectRaw('1')
                            ->from('pm_tenants as ct')
                            ->whereColumn('ct.id', 'pm_conversations.pm_tenant_id')
                            ->whereIn('ct.agent_user_id', AgentWorkspaceScope::workspaceOwnerIds() ?: [$agentId]);
                    });
                }

                if (Schema::hasTable('property_landlord')) {
                    $scope->orWhereExists(function ($landlords) use ($ownerIds): void {
                        $landlords->selectRaw('1')
                            ->from('property_landlord as pl')
                            ->join('properties as lp', 'lp.id', '=', 'pl.property_id')
                            ->whereColumn('pl.user_id', 'pm_conversations.contact_id')
                            ->where('pm_conversations.contact_type', 'landlord')
                            ->whereIn('lp.agent_user_id', $ownerIds);
                    });
                }
                if (Schema::hasTable('employees') && Schema::hasColumn('employees', 'agent_user_id')) {
                    $scope->orWhereExists(function ($employees) use ($ownerIds): void {
                        $employees->selectRaw('1')
                            ->from('employees as ce')
                            ->whereColumn('ce.id', 'pm_conversations.contact_id')
                            ->where('pm_conversations.contact_type', 'staff')
                            ->whereIn('ce.agent_user_id', $ownerIds);
                    });
                }
                if (Schema::hasTable('pm_listing_leads')) {
                    $scope->orWhereExists(function ($prospects) use ($ownerIds): void {
                        $prospects->selectRaw('1')
                            ->from('pm_listing_leads as cl')
                            ->join('property_units as pu', 'pu.id', '=', 'cl.property_unit_id')
                            ->join('properties as lp', 'lp.id', '=', 'pu.property_id')
                            ->whereColumn('cl.id', 'pm_conversations.contact_id')
                            ->where('pm_conversations.contact_type', 'prospect')
                            ->whereIn('lp.agent_user_id', $ownerIds);
                    });
                }
                if (Schema::hasTable('pm_vendors') && Schema::hasColumn('pm_vendors', 'agent_user_id')) {
                    $scope->orWhereExists(function ($vendors) use ($ownerIds): void {
                        $vendors->selectRaw('1')
                            ->from('pm_vendors as cv')
                            ->whereColumn('cv.id', 'pm_conversations.contact_id')
                            ->where('pm_conversations.contact_type', 'vendor')
                            ->whereIn('cv.agent_user_id', $ownerIds);
                    });
                }
                if (Schema::hasTable('pm_maintenance_jobs')
                    && Schema::hasTable('pm_maintenance_requests')
                    && Schema::hasTable('property_units')
                    && Schema::hasTable('properties')
                    && Schema::hasColumn('properties', 'agent_user_id')) {
                    $scope->orWhereExists(function ($jobs) use ($ownerIds): void {
                        $jobs->selectRaw('1')
                            ->from('pm_maintenance_jobs as cvj')
                            ->join('pm_maintenance_requests as cvr', 'cvr.id', '=', 'cvj.pm_maintenance_request_id')
                            ->join('property_units as cvu', 'cvu.id', '=', 'cvr.property_unit_id')
                            ->join('properties as cvp', 'cvp.id', '=', 'cvu.property_id')
                            ->whereColumn('cvj.pm_vendor_id', 'pm_conversations.contact_id')
                            ->where('pm_conversations.contact_type', 'vendor')
                            ->whereIn('cvp.agent_user_id', $ownerIds);
                    });
                }
            });
        });
    }

    public function messages(): HasMany
    {
        return $this->hasMany(PmConversationMessage::class, 'conversation_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(PmTenant::class, 'pm_tenant_id');
    }
}
