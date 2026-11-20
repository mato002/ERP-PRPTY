<?php

namespace App\Services\Property;

use App\Models\PmTenant;
use Carbon\Carbon;
use Dompdf\Dompdf;
use Dompdf\Options;

final class TenantStatementPdfService
{
    public function statementData(PmTenant $tenant, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $ledger = app(TenantStatementLedgerService::class)->build($tenant, $from, $to);
        $balance = (float) $ledger['openingBalance'];
        $rows = [];
        if ($from) {
            $rows[] = [
                'date' => $from->toDateString(), 'type' => 'Opening balance', 'ref' => 'B/F',
                'description' => 'Balance brought forward', 'debit' => 0.0, 'credit' => 0.0,
                'balance' => $balance,
            ];
        }
        foreach ($ledger['entries'] as $entry) {
            $debit = (float) ($entry['debit'] ?? 0);
            $credit = (float) ($entry['credit'] ?? 0);
            $balance += $debit - $credit;
            $rows[] = [
                'date' => (string) ($entry['date'] ?? ''),
                'type' => (string) ($entry['type'] ?? ''),
                'ref' => (string) ($entry['ref'] ?? ''),
                'description' => (string) ($entry['description'] ?? ''),
                'debit' => $debit,
                'credit' => $credit,
                'balance' => round($balance, 2),
            ];
        }

        return [
            'tenant' => $tenant,
            'rows' => $rows,
            'openingBalance' => (float) $ledger['openingBalance'],
            'closingBalance' => round($balance, 2),
            'from' => $from,
            'to' => $to,
            'branding' => \App\Support\Property\PropertyWorkspaceBranding::documentSnapshot((int) ($tenant->agent_user_id ?? 0) ?: null),
        ];
    }

    public function buildBinary(PmTenant $tenant, ?Carbon $from = null, ?Carbon $to = null): string
    {
        $options = new Options();
        $options->set('isRemoteEnabled', true);
        $options->set('chroot', public_path());
        $options->set('defaultFont', 'DejaVu Sans');
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(view('property.tenant.statement_pdf', $this->statementData($tenant, $from, $to))->render(), 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
