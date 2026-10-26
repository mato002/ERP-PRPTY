<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StaffRecruitmentPosition extends Model
{
    protected $fillable = ['agent_user_id', 'title', 'department', 'description', 'employment_type', 'status', 'closes_on', 'created_by_user_id'];
    protected function casts(): array { return ['closes_on' => 'date']; }
    public function applicants(): HasMany { return $this->hasMany(StaffRecruitmentApplicant::class, 'position_id'); }
}
