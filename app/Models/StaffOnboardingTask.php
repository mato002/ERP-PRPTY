<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffOnboardingTask extends Model
{
    protected $fillable = ['employee_id','title','instructions','due_date','status','completed_by_user_id','completed_at','created_by_user_id'];
    protected function casts(): array { return ['due_date' => 'date', 'completed_at' => 'datetime']; }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
}
