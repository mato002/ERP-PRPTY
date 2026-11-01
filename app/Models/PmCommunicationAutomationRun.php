<?php

namespace App\Models;

use App\Models\Concerns\AgentWorkspaceScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PmCommunicationAutomationRun extends Model
{
    protected $table = 'pm_communication_automation_runs';

    protected $fillable = ['rule_id', 'subject_type', 'subject_id', 'occurrence_key', 'message_id', 'status', 'error'];

    protected static function booted(): void
    {
        static::addGlobalScope('agent_workspace', function (Builder $query): void {
            if (AgentWorkspaceScope::shouldApply()) {
                $ids = AgentWorkspaceScope::workspaceOwnerIds();
                $query->whereIn('rule_id', fn ($rules) => $rules->select('id')->from('pm_communication_automation_rules')->whereIn('created_by_user_id', $ids));
            }
        });
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(PmCommunicationAutomationRule::class, 'rule_id');
    }
}
