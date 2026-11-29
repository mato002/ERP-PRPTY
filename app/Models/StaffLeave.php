<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffLeave extends Model
{
    protected $fillable = [
        'employee_id',
        'cover_employee_id',
        'attachment_path',
        'leave_type',
        'start_date',
        'end_date',
        'days',
        'status',
        'form_meta',
        'notes',
        'reviewed_by_user_id',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'form_meta' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function coverEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'cover_employee_id');
    }
}
