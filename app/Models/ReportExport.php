<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportExport extends Model
{
    protected $fillable = ['user_id', 'title', 'format', 'filters', 'status', 'disk', 'path', 'failure_reason', 'downloaded_at', 'expires_at'];

    protected function casts(): array
    {
        return ['filters' => 'array', 'downloaded_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
