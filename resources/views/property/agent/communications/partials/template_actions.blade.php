@php
    $isScheduled = str_starts_with((string) $template->category, 'scheduled_');
    $isRentReminder = (string) $template->category === 'rent_reminder';
    $isAutomated = $isScheduled || $isRentReminder;
    $scheduledKey = $isScheduled ? substr((string) $template->category, strlen('scheduled_')) : null;
    $scheduledDefinition = $scheduledKey ? ($scheduledTemplateDefinitions[$scheduledKey] ?? null) : null;
    $editModalKey = 'showEditTemplate'.(int) $template->id;
@endphp

@if ($canManageCommunications ?? false)
    <div class="flex flex-wrap items-center gap-3" data-row-ignore-click>
        @unless ($isAutomated)
            <form method="post" action="{{ route('property.communications.templates.toggle', $template) }}" class="inline">
                @csrf
                @method('PATCH')
                <button type="submit" aria-label="{{ $template->is_active ? 'Disable' : 'Enable' }} {{ $template->name }}" class="relative inline-flex h-5 w-9 items-center rounded-full transition-colors {{ $template->is_active ? 'bg-blue-600' : 'bg-slate-300 dark:bg-slate-600' }}">
                    <span class="inline-block h-4 w-4 transform rounded-full bg-white transition-transform {{ $template->is_active ? 'translate-x-5' : 'translate-x-0.5' }}"></span>
                </button>
            </form>
            <form method="post" action="{{ route('property.communications.templates.destroy', $template) }}" data-swal-confirm="Delete template {{ $template->name }}?" class="inline">
                @csrf
                @method('DELETE')
                <button type="submit" class="text-xs font-semibold text-red-700 dark:text-red-300 hover:text-red-900 dark:hover:text-red-200">Delete</button>
            </form>
        @endunless

        <button type="button" @click="$data['{{ $editModalKey }}'] = true" class="text-xs font-semibold text-blue-700 dark:text-blue-300 hover:underline">Edit</button>

        <x-property.modal
            :show="$editModalKey"
            :close="$editModalKey.' = false'"
            :name="'message-template-edit-'.(int) $template->id"
            :title="$isScheduled ? 'Edit automated template' : 'Edit message template'"
            max-width="2xl"
            :close-on-escape="true"
        >
            @if ($isScheduled && $scheduledDefinition)
                <form method="post" action="{{ route('property.communications.scheduled_templates.store', absolute: false) }}" class="space-y-4">
                    @csrf
                    <div>
                        <p class="text-sm font-medium text-slate-900 dark:text-white">{{ $template->name }}</p>
                    </div>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">Fields: @foreach ($scheduledDefinition['placeholders'] as $placeholder)<code class="mr-1">{{ '{'.$placeholder.'}' }}</code>@endforeach</p>
                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Subject
                        <input name="templates[{{ $scheduledKey }}][subject]" value="{{ $template->subject }}" required maxlength="255" class="mt-1 w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-gray-900 px-3 py-2 text-sm">
                    </label>
                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Message
                        <textarea name="templates[{{ $scheduledKey }}][body]" rows="7" required maxlength="5000" class="mt-1 w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-gray-900 px-3 py-2 text-sm">{{ $template->body }}</textarea>
                    </label>
                    <div class="flex justify-end gap-2">
                        <button type="button" @click="$data['{{ $editModalKey }}'] = false" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 dark:border-slate-600 dark:text-slate-200">Cancel</button>
                        <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Save template</button>
                    </div>
                </form>
            @elseif ($isRentReminder)
                <form method="post" action="{{ route('property.communications.templates.update', $template) }}" x-data="{ channel: @js($template->channel) }" class="space-y-4">
                    @csrf
                    @method('PATCH')
                    <div>
                        <p class="text-sm font-medium text-slate-900 dark:text-white">{{ $template->name }}</p>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Rent reminder SMS · Schedule: Settings → Workflows.</p>
                    </div>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">Fields: <code>{tenant}</code>, <code>{status_message}</code>, <code>{invoice_no}</code>, <code>{unit_name}</code>, <code>{balance}</code>, <code>{due_date}</code>, <code>{payment_prompt}</code>, <code>{agent_phone}</code>.</p>
                    <input type="hidden" name="name" value="{{ $template->name }}">
                    <input type="hidden" name="channel" value="sms">
                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Message
                        <textarea name="body" rows="7" required maxlength="20000" class="mt-1 w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-gray-900 px-3 py-2 text-sm">{{ $template->body }}</textarea>
                    </label>
                    <div class="flex justify-end gap-2">
                        <button type="button" @click="$data['{{ $editModalKey }}'] = false" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 dark:border-slate-600 dark:text-slate-200">Cancel</button>
                        <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Save template</button>
                    </div>
                </form>
            @else
                <form method="post" action="{{ route('property.communications.templates.update', $template) }}" class="space-y-4">
                    @csrf
                    @method('PATCH')
                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Name
                        <input name="name" value="{{ $template->name }}" required maxlength="128" class="mt-1 w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-gray-900 px-3 py-2 text-sm">
                    </label>
                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Channel
                        <select name="channel" x-model="channel" required class="mt-1 w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-gray-900 px-3 py-2 text-sm">
                            @foreach (['sms' => 'SMS', 'email' => 'Email', 'whatsapp' => 'WhatsApp', 'system' => 'System'] as $value => $label)
                                <option value="{{ $value }}" @selected($template->channel === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Subject
                        <input name="subject" value="{{ $template->subject }}" maxlength="255" class="mt-1 w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-gray-900 px-3 py-2 text-sm">
                    </label>
                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Message
                        <textarea name="body" rows="7" required maxlength="20000" class="mt-1 w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-gray-900 px-3 py-2 text-sm">{{ $template->body }}</textarea>
                    </label>
                    <div x-show="channel === 'whatsapp'" class="grid gap-3 rounded-lg border border-emerald-200 bg-emerald-50 p-3 sm:grid-cols-2">
                        <label class="block text-xs font-medium text-slate-700">Approved Meta template name<input name="whatsapp_template_name" value="{{ $template->whatsapp_template_name }}" pattern="[a-z0-9_]+" maxlength="128" :required="channel === 'whatsapp'" class="mt-1 w-full rounded border border-slate-300 px-3 py-2 text-sm"></label>
                        <label class="block text-xs font-medium text-slate-700">Language code<input name="whatsapp_language_code" value="{{ $template->whatsapp_language_code ?: 'en' }}" maxlength="16" :required="channel === 'whatsapp'" class="mt-1 w-full rounded border border-slate-300 px-3 py-2 text-sm"></label>
                        <label class="block text-xs font-medium text-slate-700 sm:col-span-2">Body parameters in Meta order<input name="whatsapp_parameters" value="{{ implode(', ', (array) ($template->supported_variables ?? [])) }}" class="mt-1 w-full rounded border border-slate-300 px-3 py-2 text-sm" placeholder="tenant_name, unit_name, balance"></label>
                        <label class="inline-flex items-start gap-2 text-xs text-slate-700 sm:col-span-2"><input type="checkbox" name="whatsapp_meta_approved" value="1" @checked($template->whatsapp_meta_approved) :required="channel === 'whatsapp'" class="mt-0.5 rounded border-slate-300"><span>Meta has approved this template name, language, and parameter order.</span></label>
                    </div>
                    <div class="flex justify-end gap-2">
                        <button type="button" @click="$data['{{ $editModalKey }}'] = false" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 dark:border-slate-600 dark:text-slate-200">Cancel</button>
                        <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Save template</button>
                    </div>
                </form>
            @endif
        </x-property.modal>
    </div>
@else
    <span class="text-xs text-slate-500">View only</span>
@endif
