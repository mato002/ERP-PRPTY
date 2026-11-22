<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SmsWallet extends Model
{
    protected $fillable = [
        'agent_user_id',
        'balance',
    ];

    protected function casts(): array
    {
        return [
            'balance' => 'decimal:2',
        ];
    }

    public static function singleton(): self
    {
        return static::forWorkspace(null);
    }

    /** Resolve an agency wallet; null remains the legacy platform wallet. */
    public static function forWorkspace(?int $agentUserId): self
    {
        if ($agentUserId === null || $agentUserId <= 0) {
            return static::query()->whereNull('agent_user_id')->firstOrCreate([], ['balance' => 0]);
        }

        return static::query()->firstOrCreate(
            ['agent_user_id' => $agentUserId],
            ['balance' => 0],
        );
    }
}
