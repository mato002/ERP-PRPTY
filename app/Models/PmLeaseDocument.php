<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PmLeaseDocument extends Model
{
    protected $table = 'pm_lease_documents';

    protected $fillable = [
        'pm_lease_id', 'file_name', 'disk', 'path', 'mime_type', 'size_bytes', 'uploaded_by',
    ];

    public function lease(): BelongsTo
    {
        return $this->belongsTo(PmLease::class, 'pm_lease_id');
    }
}
