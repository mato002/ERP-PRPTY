<?php

namespace App\Models;

use App\Models\Concerns\AgentWorkspaceScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PmPortalAnnouncement extends Model
{
    protected $table = 'pm_portal_announcements';

    protected $fillable = [
        'workspace_agent_id', 'property_id', 'audience', 'title', 'body', 'severity', 'requires_acknowledgement',
        'status', 'published_at', 'expires_at', 'created_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'requires_acknowledgement' => 'boolean',
            'published_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('agent_workspace', function (Builder $query): void {
            if (! AgentWorkspaceScope::shouldApply()) {
                return;
            }
            $ids = AgentWorkspaceScope::workspaceOwnerIds();
            if ($ids !== []) {
                $query->where(function (Builder $scope) use ($ids): void {
                    $scope->whereIn('workspace_agent_id', $ids)->where(function ($propertyScope) use ($ids): void {
                        $propertyScope->whereNull('property_id')->orWhereIn('property_id', function ($properties) use ($ids): void {
                        $properties->select('id')->from('properties')->whereIn('agent_user_id', $ids);
                        });
                    });
                });
            }
        });
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function reads(): HasMany
    {
        return $this->hasMany(PmPortalAnnouncementRead::class, 'announcement_id');
    }
}
