<?php

namespace App\Services\Property\Integrations;

use App\Models\PmEtimsConnection;
use App\Models\PmEtimsSubmission;
use App\Models\PmInvoice;
use App\Models\PmLandlordCommissionInvoice;
use App\DataTransferObjects\Property\EtimsProviderContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class EtimsSubmissionService
{
    public function __construct(
        private readonly EtimsInvoiceDocumentFactory $documents,
        private readonly EtimsDocumentReadiness $readiness,
        private readonly EtimsProviderRegistry $providers,
    ) {}

    /** Prepare a durable, idempotent outbox item without making an external request. */
    public function prepareInvoice(PmInvoice $invoice, PmEtimsConnection $connection): PmEtimsSubmission
    {
        $invoice->loadMissing('unit.property');
        if ((int) $invoice->agent_user_id !== (int) $connection->agent_user_id
            && (int) ($invoice->unit?->property?->agent_user_id ?? 0) !== (int) $connection->agent_user_id) {
            throw new RuntimeException('The eTIMS connection and invoice must belong to the same workspace.');
        }

        $document = $this->documents->fromInvoice($invoice, [
            'pin' => (string) $connection->kra_pin,
            'branch_id' => (string) ($connection->branch_id ?? ''),
            'device_serial' => (string) ($connection->device_serial ?? ''),
            'environment' => (string) $connection->environment,
        ], (array) ($connection->tax_code_map ?? []), (array) ($connection->item_code_map ?? []));
        $issues = $this->readiness->issues($document, (array) ($connection->tax_code_map ?? []));
        if ($issues !== []) {
            throw new RuntimeException(implode(' ', $issues));
        }

        return PmEtimsSubmission::query()->firstOrCreate(
            [
                'agent_user_id' => (int) $connection->agent_user_id,
                'document_key' => $document->documentKey,
            ],
            [
                'pm_invoice_id' => (int) $invoice->id,
                'provider' => (string) $connection->provider,
                'environment' => (string) $connection->environment,
                'status' => PmEtimsSubmission::STATUS_QUEUED,
                'idempotency_key' => (string) Str::uuid(),
                'document_payload' => $document->toArray(),
            ],
        );
    }

    public function prepareCommissionInvoice(PmLandlordCommissionInvoice $invoice, PmEtimsConnection $connection): PmEtimsSubmission
    {
        if ((int) $invoice->agent_user_id !== (int) $connection->agent_user_id) {
            throw new RuntimeException('The eTIMS connection and commission invoice must belong to the same workspace.');
        }
        $document = $this->documents->fromCommissionInvoice($invoice, [
            'pin' => (string) $connection->kra_pin,
            'branch_id' => (string) ($connection->branch_id ?? ''),
            'device_serial' => (string) ($connection->device_serial ?? ''),
            'environment' => (string) $connection->environment,
        ], (array) ($connection->tax_code_map ?? []), (array) ($connection->item_code_map ?? []));
        $issues = $this->readiness->issues($document, (array) ($connection->tax_code_map ?? []));
        if ($issues !== []) throw new RuntimeException(implode(' ', $issues));

        $submission = PmEtimsSubmission::query()->firstOrCreate(
            ['agent_user_id' => (int) $connection->agent_user_id, 'document_key' => $document->documentKey],
            [
                'pm_invoice_id' => null,
                'commission_invoice_id' => (int) $invoice->id,
                'provider' => (string) $connection->provider,
                'environment' => (string) $connection->environment,
                'status' => PmEtimsSubmission::STATUS_QUEUED,
                'idempotency_key' => (string) Str::uuid(),
                'document_payload' => $document->toArray(),
            ],
        );
        $invoice->update(['status' => 'etims_queued', 'etims_error' => null]);
        return $submission;
    }

    /** Submit a prepared document. External calls occur outside the row-lock transaction. */
    public function submit(PmEtimsSubmission $submission): PmEtimsSubmission
    {
        $claim = DB::transaction(function () use ($submission): ?PmEtimsSubmission {
            $locked = PmEtimsSubmission::query()->lockForUpdate()->findOrFail($submission->id);
            if (in_array($locked->status, [PmEtimsSubmission::STATUS_SUBMITTED, PmEtimsSubmission::STATUS_SIMULATED], true)) {
                return null;
            }
            if ($locked->status === PmEtimsSubmission::STATUS_SUBMITTING
                && $locked->updated_at?->greaterThan(now()->subMinutes(5))) {
                return null;
            }
            $connection = PmEtimsConnection::query()->where('agent_user_id', $locked->agent_user_id)->first();
            if (! $connection) {
                throw new RuntimeException('Configure an eTIMS taxpayer connection before submitting.');
            }
            if ($locked->environment === 'production'
                && ($connection->status !== 'approved' || ! $connection->approved_at)) {
                throw new RuntimeException('Production eTIMS transmission is blocked until KRA approval is recorded.');
            }
            if ($locked->environment !== $connection->environment || $locked->provider !== $connection->provider) {
                throw new RuntimeException('The queued document configuration no longer matches the taxpayer connection. Prepare it again.');
            }
            $snapshot = (array) $locked->document_payload;
            if (strtoupper((string) data_get($snapshot, 'issuer.pin')) !== strtoupper((string) $connection->kra_pin)
                || (string) data_get($snapshot, 'issuer.branch_id') !== (string) ($connection->branch_id ?? '')
                || (string) data_get($snapshot, 'issuer.device_serial') !== (string) ($connection->device_serial ?? '')) {
                throw new RuntimeException('The queued taxpayer/device snapshot no longer matches the active connection. Prepare it again.');
            }
            $locked->update([
                'status' => 'submitting',
                'attempts' => (int) $locked->attempts + 1,
                'last_error' => null,
            ]);

            return $locked->fresh();
        });

        if (! $claim) {
            return $submission->fresh() ?? $submission;
        }

        try {
            $document = \App\DataTransferObjects\Property\EtimsInvoiceDocument::fromArray((array) $claim->document_payload);
            $provider = $this->providers->resolve((string) $claim->provider);
            if ($claim->environment === 'production' && $provider instanceof LocalEtimsSandboxProvider) {
                throw new RuntimeException('The local eTIMS simulator cannot submit production documents. Configure a KRA-approved production adapter.');
            }
            $connection = PmEtimsConnection::query()
                ->where('agent_user_id', $claim->agent_user_id)
                ->firstOrFail();
            $result = $provider->submitInvoice($document, new EtimsProviderContext(
                provider: (string) $connection->provider,
                environment: (string) $connection->environment,
                issuerPin: (string) $connection->kra_pin,
                branchId: (string) ($connection->branch_id ?? ''),
                deviceSerial: (string) ($connection->device_serial ?? ''),
                idempotencyKey: (string) $claim->idempotency_key,
                credentials: (array) ($connection->credentials ?? []),
                connectTimeout: (int) config('etims.timeouts.connect', 10),
                requestTimeout: (int) config('etims.timeouts.request', 45),
            ));
            $claim->update([
                'status' => $result->simulated
                    ? PmEtimsSubmission::STATUS_SIMULATED
                    : ($result->accepted ? PmEtimsSubmission::STATUS_SUBMITTED : PmEtimsSubmission::STATUS_FAILED),
                'control_number' => $result->controlNumber,
                'receipt_number' => $result->receiptNumber,
                'receipt_signature' => $result->signature,
                'qr_code' => $result->qrCode,
                'error_code' => $result->errorCode,
                'last_error' => $result->accepted ? null : $result->message,
                'response_payload' => $result->response + ['message' => $result->message, 'simulated' => $result->simulated],
                'submitted_at' => $result->accepted ? now() : null,
            ]);
        } catch (\Throwable $exception) {
            $claim->update([
                'status' => PmEtimsSubmission::STATUS_FAILED,
                'last_error' => mb_substr($exception->getMessage(), 0, 4000),
            ]);
        }

        if ((int) ($claim->commission_invoice_id ?? 0) > 0) {
            $commissionStatus = match ((string) $claim->status) {
                PmEtimsSubmission::STATUS_SUBMITTED => 'etims_submitted',
                PmEtimsSubmission::STATUS_SIMULATED => 'etims_simulated',
                PmEtimsSubmission::STATUS_FAILED => 'etims_failed',
                default => 'etims_queued',
            };
            PmLandlordCommissionInvoice::query()->whereKey((int) $claim->commission_invoice_id)->update([
                'status' => $commissionStatus,
                'etims_error' => $claim->last_error,
                'updated_at' => now(),
            ]);
        }

        return $claim->fresh() ?? $claim;
    }
}
