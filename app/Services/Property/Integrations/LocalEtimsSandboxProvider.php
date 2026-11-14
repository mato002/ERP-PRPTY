<?php

namespace App\Services\Property\Integrations;

use App\Contracts\Property\EtimsProvider;
use App\DataTransferObjects\Property\EtimsInvoiceDocument;
use App\DataTransferObjects\Property\EtimsSubmissionResult;
use App\DataTransferObjects\Property\EtimsProviderContext;

/** Local contract test only. This adapter never contacts KRA or issues a fiscal invoice. */
final class LocalEtimsSandboxProvider implements EtimsProvider
{
    public function key(): string
    {
        return 'local_sandbox';
    }

    public function submitInvoice(EtimsInvoiceDocument $document, EtimsProviderContext $context): EtimsSubmissionResult
    {
        if ($document->environment !== 'sandbox' || $context->environment !== 'sandbox') {
            return new EtimsSubmissionResult(false, errorCode: 'ENVIRONMENT_MISMATCH', message: 'Local sandbox driver refuses production documents.');
        }

        return new EtimsSubmissionResult(
            true,
            controlNumber: 'LOCAL-'.strtoupper(substr(hash('sha256', $document->documentKey), 0, 16)),
            receiptNumber: 'LOCAL-SANDBOX',
            message: 'Local contract test passed. This is not a KRA submission or fiscal receipt.',
            response: ['simulated' => true],
            simulated: true,
        );
    }
}
