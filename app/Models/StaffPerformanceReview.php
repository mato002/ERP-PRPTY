<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffPerformanceReview extends Model
{
    protected $fillable = ['employee_id', 'reviewer_user_id', 'period_start', 'period_end', 'rating', 'strengths', 'improvements', 'goals', 'status', 'published_at'];
    protected function casts(): array { return ['period_start' => 'date', 'period_end' => 'date', 'published_at' => 'datetime']; }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewer_user_id'); }
}
