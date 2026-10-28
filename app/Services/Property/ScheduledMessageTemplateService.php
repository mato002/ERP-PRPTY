<?php

namespace App\Services\Property;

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
                'body' => '{company_name}: payment of KES {amount} received. {allocation_summary} Ref {payment_reference}. Ac/No {account_number}. {paid_at}. Thank you.',
                'placeholders' => ['tenant_name', 'amount', 'allocation_summary', 'payment_reference', 'account_number', 'paid_at', 'company_name'],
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
        $templates = [];
        foreach ($this->definitions() as $key => $definition) {
            $templates[$key] = [
                'subject' => (string) PropertyPortalSetting::getGlobalValue($this->settingKey($key, 'subject'), $definition['subject']),
                'body' => (string) PropertyPortalSetting::getGlobalValue($this->settingKey($key, 'body'), $definition['body']),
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

        $template = (string) PropertyPortalSetting::getGlobalValue($this->settingKey($key, $part), $definition[$part]);
        $replace = [];
        foreach ($definition['placeholders'] as $placeholder) {
            $replace['{'.$placeholder.'}'] = (string) ($values[$placeholder] ?? '');
        }

        return strtr($template, $replace);
    }

    public function save(array $templates): void
    {
        foreach ($this->definitions() as $key => $definition) {
            foreach (['subject', 'body'] as $part) {
                if (isset($templates[$key][$part])) {
                    PropertyPortalSetting::setGlobalValue($this->settingKey($key, $part), trim((string) $templates[$key][$part]));
                }
            }
        }
    }

    private function settingKey(string $key, string $part): string
    {
        return 'scheduled_message_template_'.$key.'_'.$part;
    }
}
