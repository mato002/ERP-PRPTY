<?php

namespace App\Services\Property;

use App\Models\PmMessageLog;
use App\Models\PmTenant;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

final class TenantStatementDeliveryService
{
    public function __construct(private readonly TenantStatementPdfService $pdf) {}

    public function deliver(PmTenant $tenant, ?User $actor, string $channel, ?Carbon $from = null, ?Carbon $to = null, array $overrides = []): array
    {
        $binary = $this->pdf->buildBinary($tenant, $from, $to);
        $label = collect([$from?->format('Y-m-d'), $to?->format('Y-m-d')])->filter()->implode('_to_') ?: 'all-time';
        $filename = 'tenant-statement-'.$tenant->id.'-'.$label.'.pdf';
        $sent = [];
        $queued = [];
        $errors = [];

        if (in_array($channel, ['email', 'both'], true)) {
            $email = trim((string) ($overrides['email'] ?? $tenant->email ?? ''));
            if ($email === '') {
                $errors[] = 'Tenant has no email address on file.';
            } else {
                try {
                    Mail::raw('Please find your tenant account statement attached.', function ($mail) use ($email, $filename, $binary): void {
                        $mail->to($email)->subject('Tenant account statement')->attachData($binary, $filename, ['mime' => 'application/pdf']);
                    });
                    PmMessageLog::query()->create(['user_id' => $actor?->id, 'channel' => 'email', 'to_address' => $email, 'subject' => 'Tenant account statement', 'body' => 'Statement PDF attached.', 'delivery_status' => 'sent', 'sent_at' => now()]);
                    $sent[] = 'email';
                } catch (\Throwable $exception) {
                    report($exception);
                    $errors[] = 'Email delivery failed.';
                }
            }
        }

        if (in_array($channel, ['whatsapp', 'both'], true)) {
            $phone = trim((string) ($overrides['phone'] ?? $tenant->phone ?? ''));
            if ($phone === '') {
                $errors[] = 'Tenant has no phone number on file.';
            } else {
                $periodQuery = array_filter(['from' => $from?->toDateString(), 'to' => $to?->toDateString()]);
                $portalUrl = URL::to(route('property.tenant.statement.pdf', $periodQuery, false));
                $data = $this->pdf->statementData($tenant, $from, $to);
                $message = 'Your tenant account statement is ready. Closing balance: KES '.number_format((float) $data['closingBalance'], 2).'. Sign in to the tenant portal to download it: '.$portalUrl;
                try {
                    app(PropertyCommunicationService::class)->sendNow([
                        'channel' => 'whatsapp', 'category' => 'general_notice',
                        'purpose' => 'tenant_statement', 'subject' => 'Tenant account statement',
                        'body' => $message, 'created_by_user_id' => $actor?->id,
                        'recipient_type' => 'tenant', 'recipient_id' => (int) $tenant->id,
                    ], [$phone]);
                    $queued[] = 'whatsapp';
                } catch (\Throwable $exception) {
                    report($exception);
                    $errors[] = 'WhatsApp message could not be queued.';
                }
            }
        }

        return ['sent' => $sent, 'queued' => $queued, 'errors' => $errors];
    }
}
