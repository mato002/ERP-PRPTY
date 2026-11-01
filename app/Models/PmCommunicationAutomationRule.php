<?php

namespace App\Models;

use App\Models\Concerns\AgentWorkspaceScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PmCommunicationAutomationRule extends Model
{
    protected $table = 'pm_communication_automation_rules';

    protected $fillable = ['created_by_user_id', 'name', 'trigger_key', 'audience', 'channel', 'days_offset', 'template_id', 'settings', 'is_active', 'last_run_at'];

    protected function casts(): array
    {
        return ['settings' => 'array', 'is_active' => 'boolean', 'last_run_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('agent_workspace', fn (Builder $query) => AgentWorkspaceScope::applyByCreator($query, 'pm_communication_automation_rules'));
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(PmMessageTemplate::class, 'template_id');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(PmCommunicationAutomationRun::class, 'rule_id');
    }
}
