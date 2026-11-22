<?php

namespace App\Services\Property;

use App\Models\Employee;
use App\Models\PmMessageRecipient;
use App\Models\PmTenant;
use App\Models\PropertyPortalSetting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;

final class PropertyEmailGateway
{
    public function send(PmMessageRecipient $recipient, string $subject, string $body, iterable $attachments = []): void
    {
        $message = $recipient->message;
        $tenant = ($recipient->recipient_type ?? '') === 'tenant' && $recipient->recipient_id
            ? PmTenant::query()->find((int) $recipient->recipient_id)
            : null;
        $workspaceId = (int) ($tenant?->agent_user_id ?? Employee::query()->where('user_id', $message?->created_by_user_id)->value('agent_user_id') ?? $message?->created_by_user_id ?? 0);
        $get = static fn (string $key, ?string $default = null): ?string => PropertyPortalSetting::getWorkspaceValue($key, $default, $workspaceId ?: null);
        $password = (string) ($get('email_smtp_password', '') ?? '');
        if ($password !== '') {
            try { $password = Crypt::decryptString($password); } catch (\Throwable) { /* retain legacy plain text value */ }
        }

        $config = [
            'transport' => 'smtp',
            'host' => $get('email_smtp_host', config('mail.mailers.smtp.host')),
            'port' => (int) $get('email_smtp_port', (string) config('mail.mailers.smtp.port', 587)),
            'encryption' => $get('email_smtp_encryption', 'tls') ?: null,
            'username' => $get('email_smtp_username', config('mail.mailers.smtp.username')),
            'password' => $password ?: config('mail.mailers.smtp.password'),
            'timeout' => 15,
        ];
        $mailer = Mail::build($config);
        $fromAddress = $get('email_from_address', config('mail.from.address'));
        $fromName = $get('email_from_name', config('mail.from.name'));
        $mailer->raw($body, function ($mail) use ($recipient, $subject, $attachments, $fromAddress, $fromName): void {
            $mail->to($recipient->to_address)->subject($subject ?: '(No subject)');
            if (filter_var($fromAddress, FILTER_VALIDATE_EMAIL)) $mail->from($fromAddress, $fromName ?: null);
            foreach ($attachments as $attachment) {
                $path = storage_path('app/'.$attachment->disk.'/'.$attachment->path);
                if (is_file($path)) $mail->attach($path, ['as' => $attachment->file_name, 'mime' => $attachment->mime_type ?: null]);
            }
        });
    }
}
