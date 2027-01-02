<?php

namespace App\Services\Property;

use App\Models\PmMessageTemplate;
use App\Models\PropertyPortalSetting;

final class ScheduledMessageTemplateService
{
    /** @return array<string, array{label:string, description:string, subject:string, body:string, placeholders:list<string>}> */
    public function definitions(): array
    {
        return [
            'invoice_delivery' => [
                'label' => 'Invoice delivery',
                'description' => 'Sent when an issued invoice is delivered automatically.',
                'subject' => 'Invoice {invoice_number} from {company_name}',
                'body' => 'Hello {tenant_name}, your invoice {invoice_number} for KES {amount_due} is due {due_date}. View or pay: {view_url}',
                'placeholders' => ['tenant_name', 'invoice_number', 'amount_due', 'due_date', 'view_url', 'company_name'],
            ],
            'payment_receipt' => [
                'label' => 'Payment received',
                'description' => 'Confirmation sent after a payment is settled and posted to the tenant account.',
                'subject' => 'Payment received — KES {amount}',
                'body' => '{company_name}: payment of KES {amount} received. {allocation_summary} Ref {payment_reference}. Ac/No {account_number}. Balance KES {balance}. {paid_at}. Thank you.',
                'placeholders' => ['tenant_name', 'amount', 'allocation_summary', 'payment_reference', 'account_number', 'paid_at', 'company_name', 'balance', 'updated_balance'],
            ],
            'landlord_alert' => [
                'label' => 'Landlord portal alerts',
                'description' => 'Digest sent to landlords who opted in to portal alerts.',
                'subject' => 'Landlord portal update from {company_name}',
                'body' => "{company_name} portfolio update\n\n{updates}",
                'placeholders' => ['company_name', 'updates'],
            ],
        ];
    }

    /** @return array<string, array{subject:string,body:string}> */
    public function all(): array
    {
        $this->ensureBuiltIns();
        $templates = [];
        foreach ($this->definitions() as $key => $definition) {
            $template = $this->template($key);
            $templates[$key] = [
                'subject' => (string) ($template?->subject ?? $definition['subject']),
                'body' => (string) ($template?->body ?? $definition['body']),
            ];
        }

        return $templates;
    }

    /** @param array<string, scalar|null> $values */
    public function render(string $key, string $part, array $values): string
    {
        $definition = $this->definitions()[$key] ?? null;
        if (! $definition || ! in_array($part, ['subject', 'body'], true)) {
            return '';
        }

        $this->ensureBuiltIns();
        $template = (string) ($this->template($key)?->{$part} ?? $definition[$part]);
        $replace = [];
        foreach ($definition['placeholders'] as $placeholder) {
            $replace['{'.$placeholder.'}'] = (string) ($values[$placeholder] ?? '');
        }

        return strtr($template, $replace);
    }

    public function save(array $templates): void
    {
        $this->ensureBuiltIns();
        foreach ($this->definitions() as $key => $_definition) {
            if (! isset($templates[$key]) || ! is_array($templates[$key])) {
                continue;
            }

            $updates = [];
            foreach (['subject', 'body'] as $part) {
                if (array_key_exists($part, $templates[$key])) {
                    $updates[$part] = trim((string) $templates[$key][$part]);
                }
            }

            if ($updates !== []) {
                $this->template($key)?->update($updates);
            }
        }
    }

    /** Ensure built-in automated templates are represented in the shared message-template table. */
    public function ensureBuiltIns(): void
    {
        foreach ($this->definitions() as $key => $definition) {
            if ($this->template($key)) {
                continue;
            }

            PmMessageTemplate::query()->create([
                'name' => 'Automated: '.$definition['label'],
                'channel' => 'system',
                'category' => $this->category($key),
                // Preserve any previously customized settings as the initial table values.
                'subject' => (string) PropertyPortalSetting::getGlobalValue($this->settingKey($key, 'subject'), $definition['subject']),
                'body' => (string) PropertyPortalSetting::getGlobalValue($this->settingKey($key, 'body'), $definition['body']),
                'template_version' => 1,
                'is_active' => true,
            ]);
        }
    }

    public function isBuiltIn(PmMessageTemplate $template): bool
    {
        return str_starts_with((string) $template->category, 'scheduled_');
    }

    public function purposeLabel(PmMessageTemplate $template): string
    {
        $key = substr((string) $template->category, strlen('scheduled_'));
        $definition = $this->definitions()[$key] ?? null;

        return $definition ? $definition['label'] : ucwords(str_replace('_', ' ', (string) $template->category));
    }

    private function template(string $key): ?PmMessageTemplate
    {
        return PmMessageTemplate::query()
            ->where('category', $this->category($key))
            ->where('channel', 'system')
            ->where('is_active', true)
            ->orderByDesc('id')
            ->first();
    }

    private function category(string $key): string
    {
        return 'scheduled_'.$key;
    }

    private function settingKey(string $key, string $part): string
    {
        return 'scheduled_message_template_'.$key.'_'.$part;
    }
}
