<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PmEtimsConnection extends Model
{
    protected $table = 'pm_etims_connections';

    protected $fillable = [
        'agent_user_id', 'kra_pin', 'branch_id', 'device_serial', 'environment',
        'provider', 'status', 'credentials', 'tax_code_map', 'item_code_map', 'approved_at',
        'last_tested_at', 'last_test_message',
    ];

    protected function casts(): array
    {
        return [
            'credentials' => 'encrypted:array',
            'tax_code_map' => 'array',
            'item_code_map' => 'array',
            'approved_at' => 'datetime',
            'last_tested_at' => 'datetime',
        ];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_user_id');
    }
}
