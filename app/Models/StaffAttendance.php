<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffAttendance extends Model
{
    protected $table = 'staff_attendance';

    protected $fillable = ['employee_id', 'property_id', 'shift_id', 'work_date', 'clock_in_at', 'clock_out_at', 'break_minutes', 'status', 'notes', 'recorded_by_user_id'];

    protected function casts(): array
    {
        return ['work_date' => 'date', 'clock_in_at' => 'datetime', 'clock_out_at' => 'datetime'];
    }

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function property(): BelongsTo { return $this->belongsTo(Property::class); }
    public function shift(): BelongsTo { return $this->belongsTo(StaffShift::class, 'shift_id'); }
    public function recordedBy(): BelongsTo { return $this->belongsTo(User::class, 'recorded_by_user_id'); }
}
