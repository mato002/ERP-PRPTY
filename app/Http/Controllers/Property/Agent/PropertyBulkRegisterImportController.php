<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Services\Property\AgencyCutoverCsvImportService;
use App\Services\Property\PropertyBulkRegisterImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PropertyBulkRegisterImportController extends Controller
{
    public function template(string $type, \App\Services\Property\PropertyRegisterImportService $registers, AgencyCutoverCsvImportService $cutover)
    {
        $csv = match ($type) {
            'properties_units' => $registers->templateCsv(),
            AgencyCutoverCsvImportService::TYPE_TENANTS => $cutover->template($type),
            'opening_arrears' => "property_code,unit_label,rent_bf,garbage_bf,water_bf,as_of,tenant_name,notes\nRIFT-001,A1,12000,0,0,".now()->toDateString().",John Kamau,Opening balance at agency cutover\n",
            'opening_deposits' => "tnt_account,type,tenant_name,unit_label,amount,held,held_by,date\nTNT-0001,Rent deposit,John Kamau,A1,50000,50000,landlord,".now()->toDateString()."\n",
            'landlord_takeon', 'landlord_takeon_csv' => "property_code,landlord_email,balance,balance_date,notes\nRIFT-001,jane@example.co.ke,125000,".now()->toDateString().",Opening landlord balance at agency cutover\n",
            AgencyCutoverCsvImportService::TYPE_LANDLORDS, AgencyCutoverCsvImportService::TYPE_ACTIVE_LEASES, AgencyCutoverCsvImportService::TYPE_WATER_BASELINES => $cutover->template($type),
            default => abort(404),
        };
        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$type.'_template.csv"',
        ]);
    }

    public function index(): View
    {
        $appName = \App\Support\Property\PlatformWebsiteContent::brandNameForCurrentSite();

        return property_view('property.agent.settings.register_imports', [
            'appName' => $appName,
            'catalog' => PropertyBulkRegisterImportService::catalog(),
            'selectedType' => old('import_type', PropertyBulkRegisterImportService::TYPE_TENANTS_LEASES),
            'targetAgentUserId' => old('target_agent_user_id', 2),
            'lastImportResult' => session('register_import_last_result'),
        ]);
    }

    public function store(Request $request, PropertyBulkRegisterImportService $importer): RedirectResponse
    {
        $types = array_keys(PropertyBulkRegisterImportService::catalog());

        $data = $request->validate([
            'import_type' => ['required', 'string', Rule::in($types)],
            'register_file' => [
                'required', 'file', 'max:15360',
                function (string $attribute, mixed $value, \Closure $fail) use ($request): void {
                    if (! $value instanceof \Illuminate\Http\UploadedFile) {
                        return;
                    }

                    $extension = strtolower($value->getClientOriginalExtension());
                    $guessedExtension = strtolower((string) $value->guessExtension());
                    if ($extension !== 'xls'
                        && in_array($extension, ['csv', 'txt', 'pdf', 'xlsx'], true)
                        && in_array($guessedExtension, ['csv', 'txt', 'pdf', 'xls', 'xlsx'], true)) {
                        return;
                    }

                    $type = (string) $request->input('import_type');
                    $supportsSpreadsheetMl = in_array($type, [
                        PropertyBulkRegisterImportService::TYPE_RENT_RECEIPTS,
                        PropertyBulkRegisterImportService::TYPE_LATE_PENALTY_INVOICES,
                        PropertyBulkRegisterImportService::TYPE_TENANT_STATEMENT,
                    ], true);
                    if ($extension === 'xls' && $supportsSpreadsheetMl) {
                        try {
                            if ($type === PropertyBulkRegisterImportService::TYPE_TENANT_STATEMENT) {
                                $statement = app(\App\Services\Property\EzenTenantStatementImportService::class)
                                    ->parseSpreadsheet($value->getRealPath());
                                if (empty($statement['account']) || empty($statement['tenant'])) {
                                    $fail('This XLS does not look like an EZEN tenant statement (tenant account/name were not found).');
                                }
                            } else {
                                app(\App\Services\Property\EzenSpreadsheetMlReader::class)->readRows($value->getRealPath());
                            }
                            return;
                        } catch (\Throwable) {
                            // Fall through to the standard validation message.
                        }
                    }

                    $fail('The register file must be a CSV, TXT, PDF, XLS, or XLSX file supported by the selected import type.');
                },
            ],
            'secondary_file' => ['nullable', 'file', 'mimes:csv,txt,xls,xlsx', 'max:15360'],
            'dry_run' => ['nullable', 'boolean'],
            'property' => ['nullable', 'string', 'max:40'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50000'],
            'register_only' => ['nullable', 'boolean'],
            'include_already_paid' => ['nullable', 'boolean'],
            'enrich_only' => ['nullable', 'boolean'],
            'remittances_only' => ['nullable', 'boolean'],
            'expenses_only' => ['nullable', 'boolean'],
            'post_gl' => ['nullable', 'boolean'],
            'category' => ['nullable', 'string', 'in:remittance,commission,tax,expense'],
            'vendor' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'in:paid,partial,unpaid'],
            'include_deposits' => ['nullable', 'boolean'],
            'no_update' => ['nullable', 'boolean'],
            'sync_invoices' => ['nullable', 'boolean'],
            'target_agent_user_id' => ['nullable', 'integer', 'min:1', 'exists:users,id'],
        ]);

        $type = (string) $data['import_type'];
        $catalog = PropertyBulkRegisterImportService::catalog()[$type];
        if (! empty($catalog['secondary']) && ! $request->hasFile('secondary_file')) {
            // secondary is optional for statement balances
        }

        $options = [
            'dry_run' => $request->boolean('dry_run'),
            'property' => $data['property'] ?? null,
            'limit' => $data['limit'] ?? null,
            'register_only' => $request->boolean('register_only'),
            'include_already_paid' => $request->boolean('include_already_paid'),
            'enrich_only' => $request->boolean('enrich_only'),
            'remittances_only' => $request->boolean('remittances_only'),
            'expenses_only' => $request->boolean('expenses_only'),
            'post_gl' => $request->boolean('post_gl'),
            'category' => $data['category'] ?? null,
            'vendor' => $data['vendor'] ?? null,
            'status' => $data['status'] ?? null,
            'include_deposits' => $request->boolean('include_deposits'),
            'no_update' => $request->boolean('no_update'),
            'sync_invoices' => $request->boolean('sync_invoices'),
        ];
        if ($type === PropertyBulkRegisterImportService::TYPE_LATE_PENALTY_INVOICES
            && ($request->user()->is_super_admin ?? false)) {
            $options['agent_user_id'] = (int) ($data['target_agent_user_id'] ?? $request->user()->id);
        }

        try {
            $result = $importer->importUploaded(
                $type,
                $request->file('register_file'),
                $request->user(),
                $options,
                $request->file('secondary_file'),
            );
        } catch (\Throwable $e) {
            return back()
                ->withErrors(['register_file' => $e->getMessage()])
                ->withInput();
        }

        $summary = $result['summary'];
        $errors = is_array($summary['errors'] ?? null) ? $summary['errors'] : [];
        $warnings = is_array($summary['warnings'] ?? null) ? $summary['warnings'] : [];
        $message = $errors !== [] && ! $options['dry_run']
            ? 'Import not applied because row errors were found. Fix the errors and retry; no rows were saved.'
            : PropertyBulkRegisterImportService::formatSummaryMessage($type, $summary, (bool) $options['dry_run']);

        $lastResult = [
            'type' => $type,
            'label' => PropertyBulkRegisterImportService::catalog()[$type]['label'] ?? $type,
            'dry_run' => (bool) $options['dry_run'],
            'committed' => (bool) ($summary['committed'] ?? (! $options['dry_run'] && $errors === [])),
            'message' => $message,
            'summary' => $summary,
            'warnings' => $warnings,
            'errors' => $errors,
            'ran_at' => now()->format('Y-m-d H:i:s'),
        ];
        // Persist until the next import so warnings remain visible after SweetAlert is dismissed.
        $request->session()->put('register_import_last_result', $lastResult);
        if (in_array($type, [
            'properties_units', 'landlords_csv', 'tenants_csv', 'active_leases_csv', 'water_baselines_csv',
            'opening_arrears', 'opening_deposits', 'landlord_takeon', 'landlord_takeon_csv',
        ], true)) {
            $rawLog = \App\Models\PropertyPortalSetting::getWorkspaceValue('agency_cutover_import_log_json', '[]');
            $log = json_decode((string) $rawLog, true);
            $log = is_array($log) ? $log : [];
            array_unshift($log, [
                'type' => $type, 'label' => $lastResult['label'], 'dry_run' => $lastResult['dry_run'],
                'committed' => $lastResult['committed'], 'ran_at' => $lastResult['ran_at'],
                'created' => (int) ($summary['created'] ?? 0), 'updated' => (int) ($summary['updated'] ?? 0),
                'errors' => count($errors), 'warnings' => count($warnings),
            ]);
            \App\Models\PropertyPortalSetting::setWorkspaceValue('agency_cutover_import_log_json', json_encode(array_slice($log, 0, 40), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        }

        if ($errors !== []) {
            return redirect()
                ->route('property.settings.register_imports')
                ->with('status', $message)
                ->withErrors(['import' => implode('; ', array_slice($errors, 0, 5))])
                ->withInput(['import_type' => $type]);
        }

        return redirect()
            ->route('property.settings.register_imports')
            ->with('status', $message);
    }
}
