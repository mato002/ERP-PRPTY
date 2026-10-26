<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeDocument extends Model
{
    protected $fillable = ['employee_id', 'title', 'category', 'file_path', 'original_name', 'uploaded_by_user_id'];
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
}
