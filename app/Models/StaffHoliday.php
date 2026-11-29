<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffHoliday extends Model
{
    protected $fillable = ['agent_user_id', 'holiday_date', 'name', 'holiday_type', 'county', 'is_enabled', 'created_by_user_id'];

    protected function casts(): array
    {
        return ['holiday_date' => 'date', 'is_enabled' => 'boolean'];
    }

    public function agent(): BelongsTo { return $this->belongsTo(User::class, 'agent_user_id'); }
    public function createdBy(): BelongsTo { return $this->belongsTo(User::class, 'created_by_user_id'); }
}
