<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PmMaintenanceJobFile extends Model
{
    protected $fillable = [
        'pm_maintenance_job_id', 'role', 'disk', 'path', 'original_name', 'mime_type', 'size_bytes', 'uploaded_by',
    ];

    public function job(): BelongsTo
    {
        return $this->belongsTo(PmMaintenanceJob::class, 'pm_maintenance_job_id');
    }
}
