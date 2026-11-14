<?php

namespace App\Services\Property\Integrations;

use App\Contracts\Property\EtimsProvider;
use App\DataTransferObjects\Property\EtimsInvoiceDocument;
use App\DataTransferObjects\Property\EtimsSubmissionResult;
use App\DataTransferObjects\Property\EtimsProviderContext;
use RuntimeException;

/** Safe default until KRA approves a taxpayer device and a certified driver is installed. */
final class DisabledEtimsProvider implements EtimsProvider
{
    public function key(): string
    {
        return 'disabled';
    }

    public function submitInvoice(EtimsInvoiceDocument $document, EtimsProviderContext $context): EtimsSubmissionResult
    {
        throw new RuntimeException('eTIMS transmission is not enabled. Configure a KRA-approved sandbox or production provider first.');
    }
}
