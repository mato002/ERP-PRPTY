<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReportExportAudit extends Model
{
    protected $fillable = ['report_export_id', 'user_id', 'action', 'ip_address', 'details'];

    protected function casts(): array
    {
        return ['details' => 'array'];
    }
}
