<?php

namespace App\Services\Property\Integrations;

use App\DataTransferObjects\Property\EtimsInvoiceDocument;

final class EtimsDocumentReadiness
{
    /** @return list<string> */
    public function issues(EtimsInvoiceDocument $document, array $taxCodeMap = []): array
    {
        $issues = [];
        foreach ($document->lines as $index => $line) {
            $rateKey = $line['tax_rate'] === null ? 'exempt' : (string) (float) $line['tax_rate'];
            if (empty($line['tax_category_code']) || ! isset($taxCodeMap[$rateKey]) || trim((string) $taxCodeMap[$rateKey]) === '') {
                $issues[] = 'Line '.($index + 1).' has no configured KRA tax category mapping for '.$rateKey.'.';
            }
            if (empty($line['item_code'])) {
                $issues[] = 'Line '.($index + 1).' has no configured KRA item classification code.';
            }
        }
        if ($document->documentType === 'credit_note' && trim((string) $document->originalInvoiceNumber) === '') {
            $issues[] = 'Credit note has no original invoice reference.';
        }
        return $issues;
    }
}
