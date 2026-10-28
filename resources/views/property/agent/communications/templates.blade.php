@php
    $showTemplateFormByDefault = $errors->hasAny(['name','automation','channel','subject','body']);
    $templateModalState = ['showTemplateForm' => $showTemplateFormByDefault];
    foreach ($messageTemplates as $messageTemplate) {
        $templateModalState['showEditTemplate'.(int) $messageTemplate->id] = false;
    }
@endphp
<x-property.workspace
    title="Message templates"
    back-route="property.communications.index"
    :stats="$stats"
    :columns="$columns"
    :table-rows="$tableRows"
    empty-title="No templates"
    empty-hint="Create templates below; delete only when unused."
>
    <x-slot name="pageModalsAttributes" x-data="{!! \Illuminate\Support\Js::from($templateModalState) !!}" ></x-slot>

    <x-slot name="actions">
        <button
            type="button"
            class="inline-flex items-center justify-center gap-2 rounded-lg bg-blue-600 px-3 py-2 text-sm font-semibold text-white hover:bg-blue-700"
            data-property-modal-open="showTemplateForm" @click="showTemplateForm = true"
        >
            <i class="fa-solid fa-file-lines" aria-hidden="true"></i>
            <span>Add template</span>
        </button>
    </x-slot>

    <x-slot name="modals">
        <x-property.modal
            show="showTemplateForm"
            close="showTemplateForm = false"
            name="message-template-create"
            title="New template"
            max-width="2xl"
        >
        <form method="post" action="{{ route('property.communications.templates.store') }}" x-data="{ automation: @js(old('automation', 'manual')) }" class="space-y-3">
            @csrf
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Name</label>
                <input type="text" name="name" value="{{ old('name') }}" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Use this template for</label>
                <select name="automation" x-model="automation" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                    <option value="manual">Manual message / bulk campaign</option>
                    <option value="invoice_delivery">Automated invoice delivery</option>
                    <option value="payment_receipt">Automated payment receipt</option>
                    <option value="landlord_alert">Automated landlord portal alert</option>
                    <option value="rent_reminder">Automated rent reminder (SMS)</option>
                </select>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400" x-show="automation !== 'manual'">Automation schedule: Settings → Workflows.</p>
            </div>
            <div x-show="automation === 'manual'">
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Channel</label>
                <select name="channel" :required="automation === 'manual'" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                    <option value="sms" @selected(old('channel') === 'sms')>SMS</option>
                    <option value="email" @selected(old('channel') === 'email')>Email</option>
                </select>
            </div>
            <p x-show="automation === 'invoice_delivery'" class="text-[11px] text-slate-500">Fields: {tenant_name}, {invoice_number}, {amount_due}, {due_date}, {view_url}, {company_name}</p>
            <p x-show="automation === 'payment_receipt'" class="text-[11px] text-slate-500">Fields: {tenant_name}, {amount}, {allocation_summary}, {payment_reference}, {account_number}, {paid_at}, {company_name}</p>
            <p x-show="automation === 'landlord_alert'" class="text-[11px] text-slate-500">Fields: {company_name}, {updates}</p>
            <p x-show="automation === 'rent_reminder'" class="text-[11px] text-slate-500">Fields: {tenant}, {status_message}, {invoice_no}, {unit_name}, {balance}, {due_date}, {payment_prompt}, {agent_phone}</p>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Subject <span class="font-normal">(optional for SMS)</span></label>
                <input type="text" name="subject" value="{{ old('subject') }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Message</label>
                <textarea name="body" rows="7" required maxlength="20000" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">{{ old('body') }}</textarea>
            </div>
            <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">Save template</button>
        </form>
        </x-property.modal>
    </x-slot>

    <x-slot name="toolbar">
        <input type="search" data-table-filter="parent" autocomplete="off" placeholder="Search templates…" class="w-full min-w-0 sm:max-w-md rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-800 text-sm px-3 py-2" />
    </x-slot>

</x-property.workspace>
