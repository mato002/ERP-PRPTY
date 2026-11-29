@php
    $payrollFormHasErrors = $errors->has('period_month')
        || $errors->has('period_year')
        || $errors->has('notes')
        || $errors->has('lines')
        || collect($errors->keys())->contains(fn ($key) => is_string($key) && str_starts_with($key, 'lines.'));
@endphp
<x-property.workspace
    title="Payroll processing and control"
    subtitle="Run, approve, post, and reverse payroll with full accounting and audit controls."
    back-route="property.accounting.index"
    :stats="$stats"
>
    <x-slot name="pageModalsAttributes" x-data="{!! \Illuminate\Support\Js::from(['showRunPayrollForm' => $payrollFormHasErrors, 'showGeneratePayslipModal' => $errors->any() && ! $payrollFormHasErrors]) !!}"></x-slot>

    <x-slot name="actions">
        <button
            type="button"
            class="inline-flex items-center justify-center gap-2 rounded-lg bg-blue-600 px-3 py-2 text-sm font-semibold text-white hover:bg-blue-700"
            data-property-modal-open="showRunPayrollForm" @click="showRunPayrollForm = true"
        >
            <i class="fa-solid fa-money-check-dollar" aria-hidden="true"></i>
            <span>Run payroll</span>
        </button>
        <a href="{{ route('property.accounting.payroll.payslips') }}" class="inline-flex justify-center items-center rounded-lg border border-slate-200 dark:border-slate-600 px-3 py-2 text-sm font-medium text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/50">Payslip ledger</a>
        <button type="button" data-property-modal-open="showGeneratePayslipModal" @click="showGeneratePayslipModal = true" class="inline-flex justify-center items-center rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm font-medium text-emerald-800 hover:bg-emerald-100">Generate payslip</button>
        <a href="{{ route('property.accounting.payroll.settings') }}" class="inline-flex justify-center items-center rounded-lg border border-slate-200 dark:border-slate-600 px-3 py-2 text-sm font-medium text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/50">Payroll settings</a>
    </x-slot>

    <x-slot name="modals">
        <x-property.modal
            show="showRunPayrollForm"
            close="showRunPayrollForm = false"
            name="payroll-run"
            title="Run payroll"
            max-width="4xl"
        >
            <form method="post" action="{{ route('property.accounting.payroll.store') }}" id="payroll-run-form" class="space-y-3">
                @csrf
                <div class="grid gap-3 md:grid-cols-4">
                    <div>
                        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Month</label>
                        <input type="number" min="1" max="12" name="period_month" value="{{ old('period_month', now()->month) }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" required />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Year</label>
                        <input type="number" min="2000" max="2200" name="period_year" value="{{ old('period_year', now()->year) }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" required />
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Notes</label>
                        <input type="text" name="notes" value="{{ old('notes') }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="text-left border-b border-slate-200 dark:border-slate-700">
                                <th class="py-2 pr-2">Employee</th><th class="py-2 pr-2">Property cost centre</th><th class="py-2 pr-2">Basic</th><th class="py-2 pr-2">Allowances</th><th class="py-2 pr-2">Other deductions</th><th class="py-2 pr-2">HR inputs</th><th class="py-2">Net after statutory</th>
                            </tr>
                        </thead>
                        <tbody id="payroll-lines-body">
                            @for ($i = 0; $i < max(3, count(old('lines', []))); $i++)
                                <tr class="border-b border-slate-100 dark:border-slate-700/60">
                                    <td class="py-2 pr-2">
                                        <select name="lines[{{ $i }}][employee_id]" class="w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 px-2 py-1.5">
                                            <option value="">Select employee</option>
                                            @foreach ($employees as $emp)
                                                <option value="{{ $emp->id }}" data-tax-residency="{{ $emp->tax_residency ?? 'resident' }}" data-pension="{{ $emp->additional_pension_contribution ?? 0 }}" data-prmf="{{ $emp->post_retirement_medical_fund ?? 0 }}" data-mortgage="{{ $emp->mortgage_interest ?? 0 }}" data-insurance="{{ $emp->insurance_premiums ?? 0 }}" data-properties="@json($emp->assignedProperties->map(fn ($property) => ["id" => $property->id, "name" => $property->name])->values())" data-pay-basis="{{ $emp->pay_basis ?? '' }}" data-pay-frequency="{{ $emp->pay_frequency ?? '' }}" data-pay-rate="{{ $emp->pay_rate ?? 0 }}" @selected((int) old("lines.$i.employee_id") === (int) $emp->id)>{{ $emp->full_name ?: ('Employee #'.$emp->id) }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td class="py-2 pr-2"><select name="lines[{{ $i }}][property_id]" data-payroll-property data-old-property="{{ old("lines.$i.property_id") }}" class="w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 px-2 py-1.5 text-xs"><option value="">Shared / unallocated</option></select></td>
                                    <td class="py-2 pr-2"><input type="number" step="0.01" min="0" name="lines[{{ $i }}][basic_pay]" value="{{ old("lines.$i.basic_pay", 0) }}" class="w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 px-2 py-1.5 payroll-basic" /></td>
                                    <td class="py-2 pr-2"><input type="number" step="0.01" min="0" name="lines[{{ $i }}][allowances]" value="{{ old("lines.$i.allowances", 0) }}" class="w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 px-2 py-1.5 payroll-allowances" /></td>
                                    <td class="py-2 pr-2"><input type="number" step="0.01" min="0" name="lines[{{ $i }}][deductions]" value="{{ old("lines.$i.deductions", 0) }}" class="w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 px-2 py-1.5 payroll-deductions" /></td>
                                    <td class="py-2 pr-2 text-xs"><div data-hr-summary class="text-slate-500">Choose an employee to load HR data.</div><label class="mt-1 flex items-start gap-1.5"><input type="checkbox" name="lines[{{ $i }}][apply_hr_unpaid_leave]" value="1" data-apply-hr-unpaid disabled class="mt-0.5 rounded border-slate-300"><span>Apply approved unpaid leave</span></label><label class="mt-1 flex items-start gap-1.5"><input type="checkbox" name="lines[{{ $i }}][apply_absence_proration]" value="1" data-apply-absence disabled class="mt-0.5 rounded border-slate-300"><span>Apply absences / missed shifts</span></label><label class="mt-1 flex items-start gap-1.5"><input type="checkbox" name="lines[{{ $i }}][apply_attendance_pay]" value="1" data-apply-attendance disabled class="mt-0.5 rounded border-slate-300"><span>Use recorded hours (hourly)</span></label><div data-hr-deduction class="mt-1 text-slate-500"></div></td>
                                    <td class="py-2"><input type="text" readonly value="0.00" class="w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-gray-900/60 px-2 py-1.5 payroll-net" /></td>
                                </tr>
                            @endfor
                        </tbody>
                    </table>
                </div>
                <div class="text-sm text-slate-600 dark:text-slate-300">
                    Total Gross: <span id="grossTotal">0.00</span> |
                    Total Deductions: <span id="deductionsTotal">0.00</span> |
                    Total Net: <span id="netTotal">0.00</span>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="submit" name="action" value="save_draft" class="rounded-lg bg-slate-700 px-4 py-2 text-sm font-medium text-white">Save as Draft</button>
                    <button type="submit" name="action" value="approve" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white">Approve Payroll</button>
                </div>
            </form>
        </x-property.modal>
    </x-slot>

    <x-slot name="toolbar">
        <form method="get" action="{{ route('property.accounting.payroll') }}" class="w-full flex flex-wrap items-end gap-2">
            <input type="month" name="period" value="{{ $filters['period'] ?? '' }}" class="rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
            <select name="status" class="rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                <option value="">All statuses</option>
                @foreach (['draft','approved','posted','reversed'] as $statusOption)
                    <option value="{{ $statusOption }}" @selected(($filters['status'] ?? '') === $statusOption)>{{ ucfirst($statusOption) }}</option>
                @endforeach
            </select>
            <select name="employee_id" class="rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                <option value="0">All employees</option>
                @foreach ($employees as $emp)
                    <option value="{{ $emp->id }}" @selected((int) ($filters['employee_id'] ?? 0) === (int) $emp->id)>{{ $emp->full_name ?: ('Employee #'.$emp->id) }}</option>
                @endforeach
            </select>
            <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
            <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
            <button type="submit" class="rounded-lg border border-slate-200 dark:border-slate-600 px-3 py-2 text-sm font-medium text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/50">Apply</button>
            @include('property.agent.partials.export_dropdown', [
                'route' => 'property.accounting.payroll',
                'query' => request()->except(['export', 'page']),
            ])
            <a href="{{ route('property.accounting.payroll.p9.export', ['year' => now()->year]) }}" class="rounded-lg bg-emerald-700 px-3 py-2 text-sm font-medium text-white hover:bg-emerald-800">Download {{ now()->year }} P9 tax card CSV</a>
        </form>
    </x-slot>

    <x-slot name="secondary">
        <x-property.modal show="showGeneratePayslipModal" close="showGeneratePayslipModal = false" name="generate-payslip" title="Generate payslip" max-width="4xl">
        <form method="post" action="{{ route('property.accounting.payroll.employee.store') }}" class="space-y-3">
            @csrf
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <div class="lg:col-span-2"><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Payroll run / Period</label><select name="accounting_payroll_period_id" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2"><option value="">Select period</option>@foreach($runOptions as $runOpt)<option value="{{ $runOpt->id }}" @selected((string) old('accounting_payroll_period_id') === (string) $runOpt->id)>{{ $runOpt->label }} ({{ $runOpt->status }})</option>@endforeach</select></div>
                <div class="lg:col-span-2"><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Employee</label><select name="employee_id" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2"><option value="">Select employee</option>@foreach($employees as $emp)<option value="{{ $emp->id }}" @selected((string) old('employee_id') === (string) $emp->id)>{{ $emp->full_name ?: ('Employee #'.$emp->id) }}</option>@endforeach</select></div>
                <div><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Basic pay</label><input type="number" step="0.01" min="0" name="basic_pay" value="{{ old('basic_pay', 0) }}" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" /></div>
                <div><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Allowances</label><input type="number" step="0.01" min="0" name="allowances" value="{{ old('allowances', 0) }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" /></div>
                <div><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Other deductions</label><input type="number" step="0.01" min="0" name="deductions" value="{{ old('deductions', 0) }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" /></div>
                <label class="inline-flex items-center gap-2 text-xs text-slate-600 dark:text-slate-300"><input type="checkbox" name="send_email" value="1" @checked(old('send_email')) class="rounded border-slate-300 dark:border-slate-600" />Send via email</label>
            </div>
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4"><button type="button" @click="showGeneratePayslipModal = false" class="rounded-xl border border-slate-300 px-4 py-2 text-sm">Cancel</button><button type="submit" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700">Generate payslip</button></div>
        </form>
        </x-property.modal>
        <div class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-5 shadow-sm space-y-3">
            <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Payroll runs</h3>
            @if (empty($tableRows))
                <div class="rounded-xl border border-dashed border-slate-300 dark:border-slate-600 p-5 text-sm text-slate-600 dark:text-slate-300">
                    <p class="font-medium">No payroll runs yet.</p>
                    <p class="mt-1">Run payroll to generate employee salary postings.</p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="text-left border-b border-slate-200 dark:border-slate-700">
                                @foreach ($columns as $column)
                                    <th class="py-2 pr-3 font-medium text-slate-600 dark:text-slate-300">{{ $column }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($tableRows as $row)
                                <tr class="border-b border-slate-100 dark:border-slate-700/60 align-top">
                                    @foreach ($row as $cell)
                                        <td class="py-2 pr-3 text-slate-800 dark:text-slate-100">
                                            @if ($cell instanceof \Illuminate\Support\HtmlString)
                                                {!! $cell !!}
                                            @else
                                                {{ $cell }}
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

    </x-slot>

    @isset($paginator)
        <x-slot name="footer">
            @include('property.agent.partials.pagination_controls', ['paginator' => $paginator])
        </x-slot>
    @endisset
</x-property.workspace>

<script>
(() => {
    const form = document.getElementById('payroll-run-form');
    if (!form) return;
    const body = form.querySelector('#payroll-lines-body');
    const payrollRules = @json($payrollRules ?? []);
    let hrSummaries = {};
    let payComponents = {};
    let finalSettlements = {};
    const refreshHrInputs = async () => {
        const month = form.querySelector('[name="period_month"]')?.value;
        const year = form.querySelector('[name="period_year"]')?.value;
        if (!month || !year) return;
        try {
            const url = new URL(@json(route('property.accounting.payroll.hr_inputs')), window.location.origin);
            url.searchParams.set('period_month', month);
            url.searchParams.set('period_year', year);
            const response = await fetch(url, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('Could not load HR period data.');
            const payload = await response.json();
            hrSummaries = payload.summaries || {};
            payComponents = payload.pay_components || {};
            finalSettlements = payload.final_settlements || {};
            updateRows();
        } catch {
            body?.querySelectorAll('[data-hr-summary]').forEach((node) => { node.textContent = 'HR data is unavailable; continue with manual review.'; });
        }
    };
    const updateRows = () => {
        body?.querySelectorAll('tr').forEach((row) => {
            const select = row.querySelector('select[name$="[employee_id]"]');
            const selected = select?.selectedOptions[0];
            const summary = hrSummaries[String(select?.value || '')];
            const costCentre = row.querySelector('[data-payroll-property]');
            if (costCentre) {
                const wanted = costCentre.value || costCentre.dataset.oldProperty || '';
                let assigned = [];
                try { assigned = JSON.parse(selected?.dataset.properties || '[]'); } catch {}
                costCentre.replaceChildren(new Option('Shared / unallocated', ''));
                assigned.forEach((item) => costCentre.add(new Option(item.name, item.id)));
                if ([...costCentre.options].some((option) => option.value === String(wanted))) costCentre.value = String(wanted);
                costCentre.dataset.oldProperty = '';
            }
            if (summary && selected) {
                const month = Number(form.querySelector('[name="period_month"]')?.value || 1);
                const year = Number(form.querySelector('[name="period_year"]')?.value || new Date().getFullYear());
                summary.recurring_allowance = (payComponents[String(select.value)] || []).filter((component) => !component.property_id || String(component.property_id) === String(costCentre?.value || ''))
                    .reduce((total, component) => total + (component.frequency === 'weekly' ? Number(component.amount) * 4.333333 : (component.frequency === 'one_off' ? ((component.effective_from || '').slice(0,7) === `${year}-${String(month).padStart(2,'0')}` ? Number(component.amount) : 0) : Number(component.amount))), 0);
                const settlement = (finalSettlements[String(select.value)] || [])[0] || {};
                summary.final_settlement_gross = Number(settlement.gross || 0);
                summary.final_settlement_recoveries = Number(settlement.recoveries || 0);
            }
            const summaryNode = row.querySelector('[data-hr-summary]');
            const deductionNode = row.querySelector('[data-hr-deduction]');
            const checkbox = row.querySelector('[data-apply-hr-unpaid]');
            const absenceCheckbox = row.querySelector('[data-apply-absence]');
            const attendanceCheckbox = row.querySelector('[data-apply-attendance]');
            if (selected && selected.dataset.payBasis === 'salary') {
                const basic = row.querySelector('.payroll-basic');
                const frequency = selected.dataset.payFrequency;
                const periodFactor = frequency === 'weekly' ? 52 / 12 : (frequency === 'biweekly' ? 26 / 12 : 1);
                if (basic && Number(basic.value || 0) <= 0 && Number(selected.dataset.payRate || 0) > 0) basic.value = (Number(selected.dataset.payRate) * periodFactor).toFixed(2);
            }
            const basicValue = Number(row.querySelector('.payroll-basic')?.value || 0);
            const suggested = summary && Number(summary.working_days_in_month) > 0
                ? basicValue / Number(summary.working_days_in_month) * Number(summary.unpaid_leave_days || 0) : 0;
            if (summary) summary.suggested_unpaid_leave_deduction = suggested;
            if (summaryNode) summaryNode.textContent = summary
                ? `${summary.present_days} present · ${summary.payable_absent_days} payable absence(s) · ${summary.approved_leave_days} leave days · ${summary.completed_shifts} complete · ${summary.scheduled_shifts} scheduled · ${summary.missed_shifts} missed · ${summary.hours_recorded} hours · ${summary.overtime_hours} OT hours · KES ${Number(summary.recurring_allowance || 0).toFixed(2)} recurring items · KES ${Number(summary.final_settlement_gross || 0).toFixed(2)} final pay`
                : 'Choose an employee to load HR data.';
            const absentDays = Number(summary?.payable_absent_days || 0);
            const missedShifts = Number(summary?.missed_shifts || 0);
            const absence = selected?.dataset.payFrequency === 'weekly'
                ? (Number(summary?.planned_shifts || 0) > 0 ? basicValue / Number(summary.planned_shifts) * missedShifts : 0)
                : (Number(summary?.working_days_in_month || 0) > 0 ? basicValue / Number(summary.working_days_in_month) * absentDays : 0);
            if (summary) {
                summary.suggested_absence_deduction = absence;
                const hourlyRate = Number(selected?.dataset.payRate || 0);
                const overtime = Number(summary.overtime_hours || 0);
                summary.hourly_attendance_pay = Math.max(0, Number(summary.hours_recorded || 0) - overtime) * hourlyRate + overtime * hourlyRate * Number(payrollRules.overtime_multiplier || 1.5);
            }
            if (deductionNode) deductionNode.textContent = summary
                ? `Unpaid leave: KES ${suggested.toFixed(2)} · Absence/missed shift: KES ${absence.toFixed(2)} · Hourly attendance estimate: KES ${Number(summary.hourly_attendance_pay || 0).toFixed(2)}`
                : '';
            if (checkbox) checkbox.disabled = !summary || !summary.can_prorate_monthly || Number(summary.unpaid_leave_days) <= 0 || basicValue <= 0;
            if (absenceCheckbox) absenceCheckbox.disabled = !summary || !payrollRules.absence_proration_enabled || selected?.dataset.payBasis !== 'salary' || !['monthly', 'weekly'].includes(selected?.dataset.payFrequency || '') || (absentDays <= 0 && missedShifts <= 0);
            if (attendanceCheckbox) attendanceCheckbox.disabled = !summary || !payrollRules.attendance_hourly_pay_enabled || selected?.dataset.payBasis !== 'hourly' || Number(summary.hours_recorded || 0) <= 0;
        });
        recalc();
    };
    const statutoryEstimate = (gross, profile) => {
        if (gross <= 0) return 0;
        const year = Number(form.querySelector('[name="period_year"]')?.value || new Date().getFullYear());
        const month = Number(form.querySelector('[name="period_month"]')?.value || new Date().getMonth() + 1);
        const upper = year > 2026 || (year === 2026 && month >= 2) ? 108000 : 72000;
        const nssf = Math.min(gross, upper) * 0.06;
        const shif = Math.max(300, gross * 0.0275);
        const ahl = gross * 0.015;
        const pension = Math.min(30000, nssf + Number(profile.pension || 0));
        const prmf = Math.min(15000, Number(profile.prmf || 0));
        const mortgage = Math.min(30000, Number(profile.mortgage || 0));
        let remaining = Math.max(0, gross - pension - shif - ahl - prmf - mortgage);
        let tax = 0;
        [[24000, .10], [8333, .25], [467667, .30], [300000, .325], [Infinity, .35]].forEach(([width, rate]) => {
            const portion = Math.min(remaining, width);
            tax += portion * rate;
            remaining -= portion;
        });
        const personalRelief = profile.residency === 'non_resident' ? 0 : 2400;
        const insuranceRelief = Math.min(5000, Number(profile.insurance || 0) * .15);
        const ahlRelief = profile.residency === 'non_resident' ? 0 : Math.min(9000, ahl * .15);
        return nssf + shif + ahl + Math.max(0, tax - personalRelief - insuranceRelief - ahlRelief);
    };
    const recalc = () => {
        let gross = 0, ded = 0, net = 0;
        body?.querySelectorAll('tr').forEach((row) => {
            const basic = parseFloat(row.querySelector('.payroll-basic')?.value || '0');
            const allowances = parseFloat(row.querySelector('.payroll-allowances')?.value || '0');
            const deductions = parseFloat(row.querySelector('.payroll-deductions')?.value || '0');
            const selectedId = row.querySelector('select[name$="[employee_id]"]')?.value || '';
            const hrDeduction = row.querySelector('[data-apply-hr-unpaid]')?.checked
                ? Number(hrSummaries[String(selectedId)]?.suggested_unpaid_leave_deduction || 0) : 0;
            const summary = hrSummaries[String(selectedId)] || {};
            const absenceDeduction = row.querySelector('[data-apply-absence]')?.checked ? Number(summary.suggested_absence_deduction || 0) : 0;
            const applyHourly = row.querySelector('[data-apply-attendance]')?.checked;
            const lineGross = applyHourly
                ? Math.max(0, Number(summary.hourly_attendance_pay || 0) + allowances + Number(summary.recurring_allowance || 0) + Number(summary.final_settlement_gross || 0))
                : Math.max(0, basic + allowances + Number(summary.recurring_allowance || 0) + Number(summary.final_settlement_gross || 0) - hrDeduction - absenceDeduction);
            const selected = row.querySelector('select[name$="[employee_id]"] option:checked');
            const statutory = statutoryEstimate(lineGross, {
                residency: selected?.dataset.taxResidency || 'resident',
                pension: selected?.dataset.pension || 0,
                prmf: selected?.dataset.prmf || 0,
                mortgage: selected?.dataset.mortgage || 0,
                insurance: selected?.dataset.insurance || 0,
            });
            const lineNet = lineGross - deductions - Number(summary.final_settlement_recoveries || 0) - statutory;
            const netEl = row.querySelector('.payroll-net');
            if (netEl) netEl.value = lineNet.toFixed(2);
            gross += lineGross;
            ded += deductions + Number(summary.final_settlement_recoveries || 0) + statutory;
            net += lineNet;
        });
        const grossEl = document.getElementById('grossTotal');
        const dedEl = document.getElementById('deductionsTotal');
        const netEl = document.getElementById('netTotal');
        if (grossEl) grossEl.textContent = gross.toFixed(2);
        if (dedEl) dedEl.textContent = ded.toFixed(2);
        if (netEl) netEl.textContent = net.toFixed(2);
    };
    const handleFormChange = (e) => {
        if (e.target.matches('[name="period_year"], [name="period_month"]')) refreshHrInputs();
        if (e.target.matches('[name$="[employee_id]"]')) updateRows();
        if (e.target.matches('[data-payroll-property]')) updateRows();
        if (e.target.matches('.payroll-basic')) updateRows();
        if (e.target.matches('.payroll-allowances, .payroll-deductions, [data-apply-hr-unpaid], [data-apply-absence], [data-apply-attendance]')) recalc();
    };
    form.addEventListener('input', handleFormChange);
    form.addEventListener('change', handleFormChange);
    refreshHrInputs();
})();
</script>
