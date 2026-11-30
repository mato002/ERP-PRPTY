@php
    $typeOptions = $typeOptions ?? [];
    $parentOptions = $parentOptions ?? [];
    $usageOptions = $usageOptions ?? [];
    $approvalUsers = $approvalUsers ?? collect();
@endphp

<div
    id="coa-page-modals"
    x-data="{
        showCreate: false,
        editAction: '',
        editing: false,
        showApprovals: false,
        approvalAction: '',
        showDisable: false,
        disableAction: '',
        disableDetails: ''
    }"
>
    <x-property.modal
        show="showCreate"
        close="showCreate = false"
        name="coa-create"
        title="Add account"
        max-width="2xl"
    >
        <x-slot name="header"><h2 class="text-base font-semibold" x-text="editing ? 'Edit account' : 'Add account'"></h2></x-slot>
        <form id="coa-account-form" method="post" action="{{ route('property.accounting.gl.chart_accounts.store') }}" class="grid gap-3 sm:grid-cols-2">
            @csrf
            <input id="coa-method" type="hidden" name="_method" value="">
            <div><label class="text-xs">Account code</label><input id="coa-code" required name="code" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm" /></div>
            <div><label class="text-xs">Account name</label><input id="coa-name" required name="name" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm" /></div>
            <div><label class="text-xs">Account type</label><select id="coa-type" name="type" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">@foreach ($typeOptions as $t)<option value="{{ $t }}">{{ ucfirst($t) }}</option>@endforeach</select></div>
            <div><label class="text-xs">Parent account</label><select id="coa-parent" name="parent_id" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"><option value="">—</option>@foreach ($parentOptions as $p)<option value="{{ $p['id'] }}">{{ $p['label'] }}</option>@endforeach</select></div>
            <div><label class="text-xs">Normal balance</label><select id="coa-normal" name="normal_balance" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"><option value="debit">Debit</option><option value="credit">Credit</option></select></div>
            <div><label class="text-xs">Default usage mapping</label><select id="coa-usage" name="default_usage" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"><option value="">—</option>@foreach ($usageOptions as $u)<option value="{{ $u }}">{{ ucfirst($u) }}</option>@endforeach</select></div>
            <div><label class="inline-flex items-center gap-2 text-xs"><input id="coa-control" type="checkbox" name="is_control_account" value="1"> Is control account</label></div>
            <div><label class="text-xs">Status</label><select id="coa-status" name="status" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"><option value="active">Active</option><option value="disabled">Disabled</option></select></div>
            <fieldset class="sm:col-span-2 rounded-xl border border-slate-200 p-3 space-y-3">
                <legend class="px-1 text-sm font-semibold">Posting approval controls</legend>
                <p class="text-xs text-slate-500">Use these rules to require approval before journals post to this account.</p>
                <div class="flex flex-wrap gap-x-5 gap-y-2 text-xs">
                    <label class="inline-flex items-center gap-2"><input id="coa-controlled" type="checkbox" name="is_controlled_account" value="1"> Controlled account</label>
                    <label class="inline-flex items-center gap-2"><input id="coa-requires-approval" type="checkbox" name="control_requires_approval" value="1"> Require approval</label>
                    <label class="inline-flex items-center gap-2"><input id="coa-always-approval" type="checkbox" name="control_always_require_approval" value="1"> Always require approval</label>
                    <label class="inline-flex items-center gap-2"><input id="coa-threshold-enabled" type="checkbox" name="control_threshold_enabled" value="1"> Apply minimum amount</label>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><label class="text-xs">Minimum amount (KES)</label><input id="coa-threshold" type="number" min="0" step="0.01" name="control_threshold_amount" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"></div>
                    <div><label class="text-xs">Applies to</label><select id="coa-applies-to" name="control_applies_to" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"><option value="both">Debits and credits</option><option value="debit">Debits only</option><option value="credit">Credits only</option></select></div>
                    <div><label class="text-xs">Approver rule</label><select id="coa-approval-type" name="control_approval_type" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"><option value="any">Any named approver</option><option value="all">All named approvers</option><option value="role">Specific role</option></select></div>
                    <div><label class="text-xs">Required role</label><input id="coa-approval-role" name="control_approval_role" maxlength="80" placeholder="Role name" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"></div>
                    <div class="sm:col-span-2"><label class="text-xs">Named approvers (optional)</label><select id="coa-approvers" name="approver_user_ids[]" multiple size="4" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">
                        @foreach ($approvalUsers as $approvalUser)
                            <option value="{{ $approvalUser->id }}">{{ $approvalUser->name }} — {{ $approvalUser->email }}</option>
                        @endforeach
                    </select><p class="mt-1 text-xs text-slate-500">Only staff accounts linked to this workspace are listed. Hold Ctrl (Windows) or Command (Mac) to select more than one.</p></div>
                </div>
            </fieldset>
            <div class="sm:col-span-2 text-xs text-slate-500">Suggested code ranges: 1000-1999 Assets, 2000-2999 Liabilities, 3000-3999 Equity, 4000-4999 Income, 5000-5999 Expenses.</div>
            <div class="sm:col-span-2">
                <button class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700" type="submit" x-text="editing ? 'Save account' : 'Create account'"></button>
            </div>
        </form>
    </x-property.modal>

    <x-property.modal
        show="showApprovals"
        close="showApprovals = false"
        name="coa-approval-controls"
        title="Posting approval rules"
        max-width="2xl"
    >
        <form id="coa-approval-form" method="post" action="" class="space-y-4">
            @csrf
            @method('PATCH')
            <div>
                <h3 id="coa-approval-account" class="font-semibold text-slate-900 dark:text-white"></h3>
                <p class="mt-1 text-sm text-slate-500">Control when journals to this account need review before posting.</p>
            </div>
            <div class="flex flex-wrap gap-x-5 gap-y-2 text-sm">
                <label class="inline-flex items-center gap-2"><input id="approval-controlled" type="checkbox" name="is_controlled_account" value="1"> Controlled account</label>
                <label class="inline-flex items-center gap-2"><input id="approval-required" type="checkbox" name="control_requires_approval" value="1"> Require approval</label>
                <label class="inline-flex items-center gap-2"><input id="approval-always" type="checkbox" name="control_always_require_approval" value="1"> Always require approval</label>
                <label class="inline-flex items-center gap-2"><input id="approval-threshold-enabled" type="checkbox" name="control_threshold_enabled" value="1"> Apply minimum amount</label>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <div><label for="approval-threshold" class="text-sm">Minimum amount (KES)</label><input id="approval-threshold" type="number" min="0" step="0.01" name="control_threshold_amount" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"></div>
                <div><label for="approval-applies-to" class="text-sm">Applies to</label><select id="approval-applies-to" name="control_applies_to" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"><option value="both">Debits and credits</option><option value="debit">Debits only</option><option value="credit">Credits only</option></select></div>
                <div><label for="approval-type" class="text-sm">Approver rule</label><select id="approval-type" name="control_approval_type" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"><option value="any">Any named approver</option><option value="all">All named approvers</option><option value="role">Specific role</option></select></div>
                <div><label for="approval-role" class="text-sm">Required role</label><input id="approval-role" name="control_approval_role" maxlength="80" placeholder="Role name" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"></div>
                <div class="sm:col-span-2"><label for="approval-users" class="text-sm">Named approvers (optional)</label><select id="approval-users" name="approver_user_ids[]" multiple size="5" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">
                    @foreach ($approvalUsers as $approvalUser)
                        <option value="{{ $approvalUser->id }}">{{ $approvalUser->name }} — {{ $approvalUser->email }}</option>
                    @endforeach
                </select><p class="mt-1 text-xs text-slate-500">Only staff accounts linked to this workspace are available.</p></div>
            </div>
            <button type="submit" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white">Save approval rules</button>
        </form>
    </x-property.modal>

    <x-property.modal
        show="showDisable"
        close="showDisable = false"
        name="coa-disable"
        title="Disable account"
        max-width="lg"
    >
        <p class="text-sm text-slate-600 dark:text-slate-300" x-text="disableDetails"></p>
        <form :action="disableAction" method="post" class="mt-4">
            @csrf
            <input type="hidden" name="confirm" value="yes" />
            <div class="flex flex-wrap items-center gap-2">
                <button type="submit" class="rounded-xl bg-rose-600 px-4 py-2 text-sm font-medium text-white hover:bg-rose-700">Disable account</button>
                <button type="button" @click="showDisable = false" class="rounded-xl border border-slate-300 px-4 py-2 text-sm">Cancel</button>
            </div>
        </form>
    </x-property.modal>
</div>

<script>
    (function () {
        if (window.__coaModalsBound) {
            return;
        }
        window.__coaModalsBound = true;

        const rootId = 'coa-page-modals';
        const disableUrlTemplate = @json(route('property.accounting.gl.chart_accounts.disable', ['account' => '__ID__']));
        const approvalUrlTemplate = @json(route('property.accounting.gl.chart_accounts.approval_controls', ['account' => '__ID__']));

        const data = () => window.Alpine?.$data(document.getElementById(rootId));

        window.openCoaCreateModal = function () {
            const state = data();
            if (state) {
                state.editing = false;
                document.getElementById('coa-account-form').action = @json(route('property.accounting.gl.chart_accounts.store'));
                document.getElementById('coa-method').value = '';
                ['coa-code','coa-name'].forEach((id) => document.getElementById(id).value = '');
                document.getElementById('coa-parent').value = '';
                document.getElementById('coa-normal').value = 'debit';
                document.getElementById('coa-usage').value = '';
                document.getElementById('coa-control').checked = false;
                ['coa-controlled','coa-requires-approval','coa-always-approval','coa-threshold-enabled'].forEach((id) => document.getElementById(id).checked = false);
                document.getElementById('coa-threshold').value = '';
                document.getElementById('coa-applies-to').value = 'both';
                document.getElementById('coa-approval-type').value = 'any';
                document.getElementById('coa-approval-role').value = '';
                Array.from(document.getElementById('coa-approvers').options).forEach((option) => option.selected = false);
                document.getElementById('coa-status').value = 'active';
                state.showCreate = true;
            }
        };

        window.openCoaEditModal = function (account) {
            const state = data();
            if (!state || !account) return;
            state.editing = true;
            document.getElementById('coa-account-form').action = @json(route('property.accounting.gl.chart_accounts.update', ['account' => '__ID__'])).replace('__ID__', String(account.id));
            document.getElementById('coa-method').value = 'PUT';
            document.getElementById('coa-code').value = account.code || '';
            document.getElementById('coa-name').value = account.name || '';
            document.getElementById('coa-type').value = account.type || 'expense';
            document.getElementById('coa-parent').value = account.parent_id || '';
            document.getElementById('coa-normal').value = account.normal_balance || 'debit';
            document.getElementById('coa-usage').value = account.usage || '';
            document.getElementById('coa-control').checked = !!account.is_control_account;
            document.getElementById('coa-controlled').checked = !!account.is_controlled_account;
            document.getElementById('coa-requires-approval').checked = !!account.control_requires_approval;
            document.getElementById('coa-always-approval').checked = !!account.control_always_require_approval;
            document.getElementById('coa-threshold-enabled').checked = !!account.control_threshold_enabled;
            document.getElementById('coa-threshold').value = account.control_threshold_amount || '';
            document.getElementById('coa-applies-to').value = account.control_applies_to || 'both';
            document.getElementById('coa-approval-type').value = account.control_approval_type || 'any';
            document.getElementById('coa-approval-role').value = account.control_approval_role || '';
            const approvers = (account.approver_user_ids || []).map(String);
            Array.from(document.getElementById('coa-approvers').options).forEach((option) => option.selected = approvers.includes(option.value));
            document.getElementById('coa-status').value = account.status || 'active';
            state.showCreate = true;
        };

        window.openCoaApprovalsModal = function (account) {
            const state = data();
            if (!state || !account) return;
            document.getElementById('coa-approval-form').action = approvalUrlTemplate.replace('__ID__', String(account.id));
            document.getElementById('coa-approval-account').textContent = `${account.code} — ${account.name}`;
            document.getElementById('approval-controlled').checked = !!account.is_controlled_account;
            document.getElementById('approval-required').checked = !!account.control_requires_approval;
            document.getElementById('approval-always').checked = !!account.control_always_require_approval;
            document.getElementById('approval-threshold-enabled').checked = !!account.control_threshold_enabled;
            document.getElementById('approval-threshold').value = account.control_threshold_amount || '';
            document.getElementById('approval-applies-to').value = account.control_applies_to || 'both';
            document.getElementById('approval-type').value = account.control_approval_type || 'any';
            document.getElementById('approval-role').value = account.control_approval_role || '';
            const approvers = (account.approver_user_ids || []).map(String);
            Array.from(document.getElementById('approval-users').options).forEach((option) => option.selected = approvers.includes(option.value));
            state.showApprovals = true;
        };

        window.openDisableModal = function (id, code, name, balance, txCount, mappingUsed, isProtected) {
            if (isProtected) {
                return;
            }
            const state = data();
            if (!state) {
                return;
            }
            state.disableAction = disableUrlTemplate.replace('__ID__', String(id));
            state.disableDetails = `${code} ${name} | Balance: ${balance} | Transactions: ${txCount} | Used in mappings: ${mappingUsed ? 'Yes' : 'No'}.`;
            state.showDisable = true;
        };

        window.closeDisableModal = function () {
            const state = data();
            if (state) {
                state.showDisable = false;
            }
        };

        document.addEventListener('click', (event) => {
            const target = event.target;
            if (!(target instanceof Element)) {
                return;
            }
            if (target.closest('#coa-open-create')) {
                window.openCoaCreateModal();
            }
        });
    })();
</script>
