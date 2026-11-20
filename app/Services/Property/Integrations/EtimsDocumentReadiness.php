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
            $type = trim((string) ($line['tax_type'] ?? ''));
            $rateKey = in_array($type, ['vat_16', 'zero_rated', 'exempt', 'pass_through'], true)
                ? $type
                : ($line['tax_rate'] === null ? 'exempt' : (string) (float) $line['tax_rate']);
            $legacyKey = $line['tax_rate'] === null ? 'exempt' : (string) (float) $line['tax_rate'];
            if (empty($line['tax_category_code']) || (! isset($taxCodeMap[$rateKey]) && ! isset($taxCodeMap[$legacyKey])) || trim((string) ($taxCodeMap[$rateKey] ?? $taxCodeMap[$legacyKey] ?? '')) === '') {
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
