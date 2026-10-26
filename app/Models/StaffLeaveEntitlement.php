<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffLeaveEntitlement extends Model
{
    protected $fillable = ['employee_id', 'leave_type', 'year', 'entitled_days', 'carried_days', 'notes', 'updated_by_user_id'];
    protected function casts(): array { return ['year' => 'integer', 'entitled_days' => 'decimal:2', 'carried_days' => 'decimal:2']; }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
}
