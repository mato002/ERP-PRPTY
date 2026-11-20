<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PmTenantMoveoutCase extends Model
{
    protected $fillable = ['pm_lease_id', 'pm_tenant_id', 'property_unit_id', 'pm_tenant_notice_id', 'notice_received_on', 'vacate_on', 'status', 'checklist', 'final_meter_readings', 'final_utility_invoice_id', 'utilities_settled_at', 'completed_at', 'created_by'];

    protected function casts(): array { return ['notice_received_on' => 'date', 'vacate_on' => 'date', 'checklist' => 'array', 'final_meter_readings' => 'array', 'utilities_settled_at' => 'datetime', 'completed_at' => 'datetime']; }
    public function lease(): BelongsTo { return $this->belongsTo(PmLease::class, 'pm_lease_id'); }
    public function tenant(): BelongsTo { return $this->belongsTo(PmTenant::class, 'pm_tenant_id'); }
    public function unit(): BelongsTo { return $this->belongsTo(PropertyUnit::class, 'property_unit_id'); }
    public function notice(): BelongsTo { return $this->belongsTo(PmTenantNotice::class, 'pm_tenant_notice_id'); }
    public function finalUtilityInvoice(): BelongsTo { return $this->belongsTo(PmInvoice::class, 'final_utility_invoice_id'); }
}
