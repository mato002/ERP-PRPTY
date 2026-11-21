<?php

namespace App\Models;

use App\Models\Concerns\AgentWorkspaceScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PmEtimsSubmission extends Model
{
    public const STATUS_QUEUED = 'queued';
    public const STATUS_SUBMITTING = 'submitting';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_SIMULATED = 'simulated';
    public const STATUS_FAILED = 'failed';

    protected $table = 'pm_etims_submissions';

    protected $fillable = [
        'agent_user_id', 'pm_invoice_id', 'commission_invoice_id', 'document_key', 'provider', 'environment', 'status',
        'idempotency_key', 'document_payload', 'response_payload', 'control_number',
        'receipt_number', 'receipt_signature', 'qr_code', 'error_code', 'last_error',
        'attempts', 'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'document_payload' => 'encrypted:array',
            'response_payload' => 'encrypted:array',
            'attempts' => 'integer',
            'submitted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('agent_workspace', function (Builder $query): void {
            if (AgentWorkspaceScope::shouldApply()) {
                AgentWorkspaceScope::whereWorkspaceOwner($query, 'pm_etims_submissions.agent_user_id');
            }
        });
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(PmInvoice::class, 'pm_invoice_id');
    }

    public function commissionInvoice(): BelongsTo
    {
        return $this->belongsTo(PmLandlordCommissionInvoice::class, 'commission_invoice_id');
    }
}
