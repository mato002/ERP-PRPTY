<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffRecruitmentApplicant extends Model
{
    protected $fillable = ['position_id', 'employee_id', 'full_name', 'email', 'phone', 'stage', 'notes', 'resume_path', 'created_by_user_id'];
    public function position(): BelongsTo { return $this->belongsTo(StaffRecruitmentPosition::class, 'position_id'); }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
}
