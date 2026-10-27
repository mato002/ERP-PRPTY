<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PmLeaseParty extends Model
{
    protected $fillable = ['pm_lease_id', 'pm_tenant_id', 'role', 'payment_share_percent', 'is_primary_payer', 'effective_from', 'effective_to'];

    protected function casts(): array { return ['payment_share_percent' => 'decimal:3', 'is_primary_payer' => 'boolean', 'effective_from' => 'date', 'effective_to' => 'date']; }
    public function lease(): BelongsTo { return $this->belongsTo(PmLease::class, 'pm_lease_id'); }
    public function tenant(): BelongsTo { return $this->belongsTo(PmTenant::class, 'pm_tenant_id'); }
}
