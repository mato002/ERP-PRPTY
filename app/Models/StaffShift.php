<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffShift extends Model
{
    protected $fillable = [
        'employee_id', 'property_id', 'relief_employee_id', 'shift_date', 'starts_at', 'ends_at',
        'break_minutes', 'status', 'notes', 'created_by_user_id',
    ];

    protected function casts(): array
    {
        return ['shift_date' => 'date', 'break_minutes' => 'integer'];
    }

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function property(): BelongsTo { return $this->belongsTo(Property::class); }
    public function reliefEmployee(): BelongsTo { return $this->belongsTo(Employee::class, 'relief_employee_id'); }
    public function createdBy(): BelongsTo { return $this->belongsTo(User::class, 'created_by_user_id'); }
}
