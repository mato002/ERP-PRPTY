<?php

namespace App\Jobs;

use App\Models\Employee;
use App\Models\PmPayment;
use App\Models\User;
use App\Services\BulkSmsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class NotifyPaymentReversalReviewJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $uniqueFor = 1800;

    public function __construct(public readonly int $paymentId)
    {
        $this->onQueue('default');
    }

    public function uniqueId(): string
    {
        return 'payment-reversal-review-'.$this->paymentId;
    }

    public function handle(BulkSmsService $sms): void
    {
        $payment = PmPayment::query()->with('tenant')->find($this->paymentId);
        if (! $payment || ! data_get($payment->meta, 'daraja_reversal.review_required')) return;
        $ownerId = (int) ($payment->agent_user_id ?? $payment->tenant?->agent_user_id ?? 0);
        $userIds = $ownerId > 0 ? [$ownerId] : [];
        if ($ownerId > 0 && class_exists(Employee::class)) {
            $employees = Employee::query()->where('agent_user_id', $ownerId)->whereNotNull('user_id');
            if (\Illuminate\Support\Facades\Schema::hasColumn('employees', 'employment_status')) $employees->whereIn('employment_status', ['active', 'onboarding', 'on_leave']);
            $userIds = array_merge($userIds, $employees->pluck('user_id')->map(fn ($id) => (int) $id)->all());
        }
        $recipients = User::query()->whereIn('id', array_unique($userIds))->get();
        $recipients = $recipients->filter(function (User $user) use ($ownerId): bool {
            if ((int) $user->id === $ownerId) return true;
            return $user->pmRoles()->whereIn('slug', ['admin', 'accountant', 'property_accountant', 'property_manager', 'finance_manager'])->exists();
        });
        $ref = (string) ($payment->external_ref ?: 'PAY-'.$payment->id);
        $message = 'ACTION REQUIRED: Safaricom reported a reversal for M-Pesa receipt '.$ref.' (KES '.number_format((float) $payment->amount, 2).') for tenant '.($payment->tenant?->name ?? ('#'.$payment->pm_tenant_id)).'. Review payment PAY-'.$payment->id.' in Tenant Payments.';
        foreach ($recipients as $recipient) {
            if (trim((string) $recipient->email) !== '') {
                try { Mail::raw($message, fn ($mail) => $mail->to($recipient->email)->subject('M-Pesa reversal requires review')); }
                catch (\Throwable $e) { Log::warning('M-Pesa reversal email alert failed', ['payment_id' => $payment->id, 'user_id' => $recipient->id, 'error' => $e->getMessage()]); }
            }
            if (trim((string) $recipient->phone) !== '') {
                try {
                    $result = $sms->sendNow($message, [(string) $recipient->phone], $ownerId ?: (int) $recipient->id, module: 'property');
                    if (! ($result['ok'] ?? false)) Log::warning('M-Pesa reversal SMS alert failed', ['payment_id' => $payment->id, 'user_id' => $recipient->id, 'error' => $result['error'] ?? null]);
                } catch (\Throwable $e) { Log::warning('M-Pesa reversal SMS alert failed', ['payment_id' => $payment->id, 'user_id' => $recipient->id, 'error' => $e->getMessage()]); }
            }
        }
    }
}
