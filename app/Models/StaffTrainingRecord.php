<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffTrainingRecord extends Model
{
    protected $fillable = ['employee_id', 'title', 'provider', 'completed_on', 'expires_on', 'certificate_path', 'notes', 'recorded_by_user_id'];
    protected function casts(): array { return ['completed_on' => 'date', 'expires_on' => 'date']; }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
}
