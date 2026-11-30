<?php

namespace App\Services\Property\Integrations;

use App\Contracts\Property\EtimsProvider;
use App\DataTransferObjects\Property\EtimsInvoiceDocument;
use App\DataTransferObjects\Property\EtimsProviderContext;
use App\DataTransferObjects\Property\EtimsSubmissionResult;
use RuntimeException;

/** Local contract simulation only. Never issues a KRA control unit receipt. */
final class LocalEtimsSandboxProvider implements EtimsProvider
{
    public function key(): string
    {
        return 'local_sandbox';
    }

    public function submitInvoice(EtimsInvoiceDocument $document, EtimsProviderContext $context): EtimsSubmissionResult
    {
        if ($context->environment !== 'sandbox' || $document->environment !== 'sandbox') {
            throw new RuntimeException('The local eTIMS simulator only accepts sandbox documents.');
        }

        return new EtimsSubmissionResult(
            accepted: true,
            message: 'Local eTIMS contract simulation completed. No data was sent to KRA and no fiscal receipt was issued.',
            response: [
                'simulated' => true,
                'document_key' => $document->documentKey,
                'invoice_number' => $document->invoiceNumber,
                'gross_amount' => $document->grossAmount,
            ],
            simulated: true,
        );
    }
}
