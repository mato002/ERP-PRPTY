<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PmApiToken extends Model
{
    protected $table = 'pm_api_tokens';

    protected $fillable = [
        'agent_user_id', 'name', 'token_hash', 'token_prefix', 'abilities',
        'last_used_at', 'expires_at', 'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'abilities' => 'array',
            'last_used_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }
}
