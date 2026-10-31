<?php

namespace App\Support\Payments;

final class KenyanCommercialBanks
{
    /** CBK directory of licensed commercial banks, July 2026. */
    public static function options(): array
    {
        return [
            'absa' => 'Absa Bank Kenya PLC',
            'access' => 'Access Bank (Kenya) PLC',
            'abc' => 'African Banking Corporation Limited (ABC Bank)',
            'boa' => 'Bank of Africa Kenya Limited',
            'baroda' => 'Bank of Baroda (Kenya) Limited',
            'boi' => 'Bank of India',
            'citi' => 'Citibank N.A. Kenya',
            'cib' => 'Commercial International Bank (CIB) Kenya Limited',
            'consolidated' => 'Consolidated Bank of Kenya Limited',
            'cooperative' => 'Co-operative Bank of Kenya Limited',
            'credit' => 'Credit Bank PLC',
            'development' => 'Development Bank of Kenya Limited',
            'dtb' => 'Diamond Trust Bank Kenya Limited',
            'dib' => 'DIB Bank Kenya Limited',
            'ecobank' => 'Ecobank Kenya Limited',
            'equity' => 'Equity Bank Kenya Limited',
            'family' => 'Family Bank Limited',
            'gtbank' => 'Guaranty Trust Bank (K) Limited',
            'guardian' => 'Guardian Bank Limited',
            'gulf_african' => 'Gulf African Bank Limited',
            'habib' => 'Habib Bank A.G. Zurich',
            'im' => 'I&M Bank Limited',
            'kcb' => 'KCB Bank Kenya Limited',
            'kingdom' => 'Kingdom Bank Limited',
            'middle_east' => 'Middle East Bank (K) Limited',
            'm_oriental' => 'M-Oriental Bank Limited',
            'national' => 'National Bank of Kenya Limited',
            'ncba' => 'NCBA Bank Kenya PLC',
            'paramount' => 'Paramount Bank Limited',
            'premier' => 'Premier Bank Kenya Limited',
            'prime' => 'Prime Bank Limited',
            'sbm' => 'SBM Bank Kenya Limited',
            'sidian' => 'Sidian Bank Limited',
            'spire' => 'Spire Bank Limited',
            'stanbic' => 'Stanbic Bank Kenya Limited',
            'standard_chartered' => 'Standard Chartered Bank Kenya Limited',
            'uba' => 'UBA Kenya Bank Limited',
            'victoria' => 'Victoria Commercial Bank PLC',
        ];
    }
}
