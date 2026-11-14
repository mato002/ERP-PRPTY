<?php

namespace App\Contracts\Property;

use App\DataTransferObjects\Property\EtimsInvoiceDocument;
use App\DataTransferObjects\Property\EtimsSubmissionResult;
use App\DataTransferObjects\Property\EtimsProviderContext;

/** Implement this contract for each KRA-approved OSCU/VSCU transport. */
interface EtimsProvider
{
    public function key(): string;

    public function submitInvoice(EtimsInvoiceDocument $document, EtimsProviderContext $context): EtimsSubmissionResult;
}
