<?php

namespace App\Services\Property;

use Carbon\CarbonInterface;

/** Effective-dated statutory payroll calculations for Kenyan employees. */
final class KenyaPayrollCalculator
{
    /** @return array<string, float|int|string> */
    public function calculate(float $gross, CarbonInterface $period, bool $resident = true, array $declared = []): array
    {
        $gross = round(max(0, $gross), 2);
        $yearFourNssf = $period->greaterThanOrEqualTo('2026-02-01');
        $lowerLimit = $yearFourNssf ? 9000.0 : 8000.0;
        $upperLimit = $yearFourNssf ? 108000.0 : 72000.0;

        $pensionable = min($gross, $upperLimit);
        $nssfEmployee = round($pensionable * 0.06, 2);
        $nssfEmployer = $nssfEmployee;
        $shif = round(max(300.0, $gross * 0.0275), 2);
        $ahlEmployee = round($gross * 0.015, 2);
        $ahlEmployer = $ahlEmployee;

        // Employee declarations are captured on the HR tax profile. Apply
        // statutory monthly limits before the PAYE bands are calculated.
        $additionalPension = max(0, (float) ($declared['additional_pension_contribution'] ?? 0));
        $pensionDeduction = min(30000.0, $nssfEmployee + $additionalPension);
        $prmf = min(15000.0, max(0, (float) ($declared['post_retirement_medical_fund'] ?? 0)));
        $mortgageInterest = min(30000.0, max(0, (float) ($declared['mortgage_interest'] ?? 0)));
        $taxable = max(0, round($gross - $shif - $ahlEmployee - $pensionDeduction - $prmf - $mortgageInterest, 2));
        $taxBeforeRelief = $this->taxByBands($taxable);
        $personalRelief = $resident ? 2400.0 : 0.0;
        $insuranceRelief = min(5000.0, round(max(0, (float) ($declared['insurance_premiums'] ?? 0)) * 0.15, 2));
        $affordableHousingRelief = $resident ? min(9000.0, round($ahlEmployee * 0.15, 2)) : 0.0;
        $paye = max(0, round($taxBeforeRelief - $personalRelief - $insuranceRelief - $affordableHousingRelief, 2));

        return [
            'ruleset' => $yearFourNssf ? 'KE-2026-02' : 'KE-2024-12',
            'gross_pay' => $gross,
            'nssf_pensionable_pay' => $pensionable,
            'nssf_lower_earnings_limit' => $lowerLimit,
            'nssf_upper_earnings_limit' => $upperLimit,
            'nssf_employee' => $nssfEmployee,
            'nssf_employer' => $nssfEmployer,
            'shif_employee' => $shif,
            'ahl_employee' => $ahlEmployee,
            'ahl_employer' => $ahlEmployer,
            'taxable_pay' => $taxable,
            'qualifying_pension_deduction' => $pensionDeduction,
            'post_retirement_medical_fund' => $prmf,
            'mortgage_interest_deduction' => $mortgageInterest,
            'paye_before_relief' => $taxBeforeRelief,
            'personal_relief' => $personalRelief,
            'insurance_relief' => $insuranceRelief,
            'affordable_housing_relief' => $affordableHousingRelief,
            'paye' => $paye,
            'employee_statutory_total' => round($nssfEmployee + $shif + $ahlEmployee + $paye, 2),
            'employer_statutory_total' => round($nssfEmployer + $ahlEmployer, 2),
            'currency' => 'KES',
        ];
    }

    private function taxByBands(float $taxable): float
    {
        $bands = [[24000.0, 0.10], [8333.0, 0.25], [467667.0, 0.30], [300000.0, 0.325], [INF, 0.35]];
        $remaining = $taxable;
        $tax = 0.0;
        foreach ($bands as [$width, $rate]) {
            $portion = min($remaining, $width);
            if ($portion > 0) {
                $tax += $portion * $rate;
                $remaining -= $portion;
            }
            if ($remaining <= 0) {
                break;
            }
        }

        return round($tax, 2);
    }
}
