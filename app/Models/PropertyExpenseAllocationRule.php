<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PropertyExpenseAllocationRule extends Model
{
    protected $fillable = [
        'agent_user_id', 'created_by', 'name', 'expense_account_id', 'offset_account_id',
        'amount', 'basis', 'property_ids', 'next_run_on', 'is_active', 'last_run_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'property_ids' => 'array',
            'next_run_on' => 'date',
            'is_active' => 'boolean',
            'last_run_at' => 'datetime',
        ];
    }
}
