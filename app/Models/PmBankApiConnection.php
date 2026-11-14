<?php

namespace App\Models;

use App\Models\Concerns\AgentWorkspaceScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PmBankApiConnection extends Model
{
    protected $table = 'pm_bank_api_connections';

    protected $fillable = ['agent_user_id', 'provider', 'environment', 'status', 'connection_config', 'last_tested_at', 'last_test_message'];

    protected function casts(): array
    {
        return [
            'connection_config' => 'encrypted:array',
            'last_tested_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('agent_workspace', function (Builder $query): void {
            if (AgentWorkspaceScope::shouldApply()) {
                AgentWorkspaceScope::whereWorkspaceOwner($query, 'pm_bank_api_connections.agent_user_id');
            }
        });
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_user_id');
    }
}
