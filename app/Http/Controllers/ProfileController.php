<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\AgentSubscription;
use App\Models\AgentSubscriptionCheckout;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Dompdf\Dompdf;
use Dompdf\Options;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        $user = $request->user();
        $currentSessionId = $request->session()->getId();
        $activeDevices = collect();

        if (Schema::hasTable('sessions')) {
            $activeDevices = DB::table('sessions')
                ->where('user_id', $user->getAuthIdentifier())
                ->orderByDesc('last_activity')
                ->limit(25)
                ->get()
                ->map(function ($session) use ($currentSessionId) {
                    $agent = (string) ($session->user_agent ?? '');

                    return (object) [
                        'id' => (string) $session->id,
                        'ip' => (string) ($session->ip_address ?? 'Unknown IP'),
                        'user_agent' => $this->friendlyDeviceLabel($agent),
                        'last_seen' => (int) ($session->last_activity ?? 0),
                        'is_current' => (string) $session->id === $currentSessionId,
                    ];
                });
        }

        $activeSystem = ($user->is_super_admin ?? false) ? 'superadmin' : 'property';
        $currentSubscription = null;
        $subscriptionCheckout = null;
        $latestCheckout = null;
        $unitCapacity = ['used' => null, 'allowed' => null];
        $billingHistory = $this->emptyBillingHistory();
        $subscriptionManagedByWorkspace = false;

        if (($user->property_portal_role ?? null) === 'agent' && Schema::hasTable('agent_subscriptions')) {
            $subscriptionOwnerId = $user->subscriptionOwnerId();
            $subscriptionManagedByWorkspace = $user->isScopedStaffLogin();
            $currentSubscription = AgentSubscription::query()
                ->with('subscriptionPackage')
                ->active()
                ->forUser($subscriptionOwnerId)
                ->orderByDesc('ends_at')
                ->first();

            $currentSubscription ??= AgentSubscription::query()
                ->with('subscriptionPackage')
                ->forUser($subscriptionOwnerId)
                ->orderByDesc('starts_at')
                ->orderByDesc('id')
                ->first();

            if (! $subscriptionManagedByWorkspace && Schema::hasTable('agent_subscription_checkouts')) {
                $latestCheckout = AgentSubscriptionCheckout::query()
                    ->with('package')
                    ->where('user_id', $subscriptionOwnerId)
                    ->latest('id')
                    ->first();

                if ($currentSubscription && filled($currentSubscription->payment_reference)) {
                    $subscriptionCheckout = AgentSubscriptionCheckout::query()
                        ->where('user_id', $subscriptionOwnerId)
                        ->where('paystack_reference', $currentSubscription->payment_reference)
                        ->first();
                }
            }

            if ($currentSubscription?->isActive() && Schema::hasTable('property_units') && Schema::hasTable('properties')) {
                $unitCapacity['used'] = (int) DB::table('property_units')
                    ->join('properties', 'properties.id', '=', 'property_units.property_id')
                    ->where('properties.agent_user_id', $subscriptionOwnerId)
                    ->count();

                if (Schema::hasTable('subscription_usage')) {
                    $unitCapacity['allowed'] = DB::table('subscription_usage')
                        ->where('agent_subscription_id', $currentSubscription->id)
                        ->where('metric', 'rentable_units')
                        ->orderByDesc('period_end')
                        ->value('quantity');
                    $unitCapacity['allowed'] = $unitCapacity['allowed'] !== null ? (int) $unitCapacity['allowed'] : null;
                }

                if ($unitCapacity['allowed'] === null && $currentSubscription->payment_reference && Schema::hasTable('agent_subscription_checkouts')) {
                    $unitCapacity['allowed'] = AgentSubscriptionCheckout::query()
                        ->where('user_id', $subscriptionOwnerId)
                        ->where('paystack_reference', $currentSubscription->payment_reference)
                        ->where('status', 'paid')
                        ->value('units_count');
                    $unitCapacity['allowed'] = $unitCapacity['allowed'] !== null ? (int) $unitCapacity['allowed'] : null;
                }

                if ($unitCapacity['allowed'] === null) {
                    $package = $currentSubscription->subscriptionPackage;
                    $unitCapacity['allowed'] = $package ? (int) ($package->included_units ?? $package->max_units ?? 0) : null;
                }
            }

            if (! $subscriptionManagedByWorkspace) {
                $billingHistory = $this->agentBillingHistory($subscriptionOwnerId);
            }
        }

        return view(($user->is_super_admin ?? false) ? 'superadmin.profile' : 'profile.edit', [
            'user' => $user,
            'activeSystem' => $activeSystem,
            'roleLabel' => $this->resolveRoleLabel($user),
            'activeDevices' => $activeDevices,
            'currentSubscription' => $currentSubscription,
            'subscriptionCheckout' => $subscriptionCheckout,
            'latestCheckout' => $latestCheckout,
            'unitCapacity' => $unitCapacity,
            'billingHistory' => $billingHistory,
            'subscriptionManagedByWorkspace' => $subscriptionManagedByWorkspace,
        ]);
    }

    private function friendlyDeviceLabel(string $userAgent): string
    {
        if ($userAgent === '') {
            return 'Unknown device';
        }

        $browser = match (true) {
            str_contains($userAgent, 'Edg/') => 'Edge',
            str_contains($userAgent, 'OPR/') => 'Opera',
            str_contains($userAgent, 'Chrome/') => 'Chrome',
            str_contains($userAgent, 'Firefox/') => 'Firefox',
            str_contains($userAgent, 'Safari/') => 'Safari',
            default => 'Browser',
        };
        $platform = match (true) {
            str_contains($userAgent, 'Windows NT 10.0') => 'Windows 10/11',
            str_contains($userAgent, 'Windows NT 6.3') => 'Windows 8.1',
            str_contains($userAgent, 'Windows NT 6.1') => 'Windows 7',
            str_contains($userAgent, 'Mac OS X') => 'macOS',
            str_contains($userAgent, 'Android') => 'Android',
            str_contains($userAgent, 'iPhone') || str_contains($userAgent, 'iPad') => 'iOS',
            str_contains($userAgent, 'Linux') => 'Linux',
            default => 'Unknown platform',
        };

        return $browser.' on '.$platform;
    }

    public function subscriptionReceipt(Request $request, string $source, int $id): Response
    {
        abort_unless(($request->user()->property_portal_role ?? null) === 'agent', 404);

        if ($source === 'checkout') {
            abort_unless(Schema::hasTable('agent_subscription_checkouts'), 404);
            $checkout = AgentSubscriptionCheckout::query()
                ->with('package')
                ->where('user_id', $request->user()->id)
                ->where('status', 'paid')
                ->findOrFail($id);
            $meta = is_array($checkout->meta) ? $checkout->meta : [];
            $snapshot = is_array($meta['pricing_snapshot'] ?? null) ? $meta['pricing_snapshot'] : [];
            $receipt = [
                'number' => $checkout->mpesa_receipt ?: ($checkout->paystack_reference ?: 'CHECKOUT-'.$checkout->id),
                'invoice_number' => null,
                'amount' => (float) $checkout->amount,
                'currency' => 'KES',
                'method' => $checkout->payment_method === 'paystack' ? 'Paystack (M-Pesa / card)' : (string) $checkout->payment_method,
                'reference' => $checkout->mpesa_receipt ?: $checkout->paystack_reference,
                'paid_at' => $checkout->paid_at,
                'package' => $checkout->package?->name ?? (\App\Support\Property\PlatformWebsiteContent::brandNameForCurrentSite().' subscription'),
                'units' => (int) $checkout->units_count,
                'billing_term' => (string) $checkout->billing_term,
                'period_start' => data_get($meta, 'activation_starts_at'),
                'period_end' => null,
                'items' => $this->receiptItemsFromCheckout($checkout, $snapshot, $meta),
            ];
        } elseif ($source === 'invoice') {
            abort_unless(Schema::hasTable('subscription_payments') && Schema::hasTable('subscription_invoices'), 404);
            $payment = DB::table('subscription_payments as payments')
                ->join('subscription_invoices as invoices', 'invoices.id', '=', 'payments.subscription_invoice_id')
                ->where('payments.user_id', $request->user()->id)
                ->where('payments.status', 'succeeded')
                ->where('payments.id', $id)
                ->first([
                    'payments.amount_ksh', 'payments.currency', 'payments.provider', 'payments.provider_reference',
                    'payments.metadata', 'payments.paid_at', 'invoices.invoice_number', 'invoices.period_start',
                    'invoices.period_end', 'invoices.items_snapshot',
                ]);
            abort_if(! $payment, 404);
            $snapshot = is_array($payment->items_snapshot) ? $payment->items_snapshot : (json_decode((string) $payment->items_snapshot, true) ?: []);
            $metadata = is_array($payment->metadata) ? $payment->metadata : (json_decode((string) $payment->metadata, true) ?: []);
            $receipt = [
                'number' => (string) $payment->invoice_number,
                'invoice_number' => (string) $payment->invoice_number,
                'amount' => (float) $payment->amount_ksh,
                'currency' => (string) $payment->currency,
                'method' => (string) ($metadata['payment_method'] ?? $payment->provider),
                'reference' => (string) ($payment->provider_reference ?? ''),
                'paid_at' => $payment->paid_at,
                'package' => (string) ($snapshot['package_name'] ?? (\App\Support\Property\PlatformWebsiteContent::brandNameForCurrentSite().' subscription')),
                'units' => (int) ($snapshot['units'] ?? 0),
                'billing_term' => (string) ($snapshot['billing_term'] ?? ''),
                'period_start' => $payment->period_start,
                'period_end' => $payment->period_end,
                'items' => collect(is_array($snapshot['items'] ?? null) ? $snapshot['items'] : [])
                    ->map(fn (array $item): array => [
                        'description' => (string) ($item['description'] ?? 'Subscription charge'),
                        'quantity' => $item['quantity'] ?? 1,
                        'amount' => (float) ($item['amount'] ?? $item['amount_ksh'] ?? 0),
                    ])
                    ->all(),
            ];
        } else {
            abort(404);
        }

        $html = view('profile.subscription_receipt', [
            'receipt' => $receipt,
            'user' => $request->user(),
        ])->render();
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4', 'portrait');
        $pdf->render();

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="subscription-receipt-'.Str::slug((string) $receipt['number']).'.pdf"',
        ]);
    }

    private function agentBillingHistory(int $userId): LengthAwarePaginator
    {
        $queries = [];

        if (Schema::hasTable('subscription_payments') && Schema::hasTable('subscription_invoices')) {
            $queries[] = DB::table('subscription_payments as payments')
                ->join('subscription_invoices as invoices', 'invoices.id', '=', 'payments.subscription_invoice_id')
                ->where('payments.user_id', $userId)
                ->where('payments.status', 'succeeded')
                ->selectRaw("'invoice' as source, payments.id as source_id, invoices.invoice_number as receipt_number, payments.provider as payment_method, payments.provider_reference as payment_reference, payments.amount_ksh as amount, payments.currency, payments.paid_at, invoices.items_snapshot as details, invoices.period_start, invoices.period_end");
        }

        if (Schema::hasTable('agent_subscription_checkouts')) {
            $queries[] = DB::table('agent_subscription_checkouts as checkouts')
                ->where('checkouts.user_id', $userId)
                ->where('checkouts.status', 'paid')
                ->selectRaw("'checkout' as source, checkouts.id as source_id, COALESCE(NULLIF(checkouts.mpesa_receipt, ''), NULLIF(checkouts.paystack_reference, ''), CONCAT('CHECKOUT-', checkouts.id)) as receipt_number, checkouts.payment_method, checkouts.paystack_reference as payment_reference, checkouts.amount, 'KES' as currency, checkouts.paid_at, checkouts.meta as details, NULL as period_start, NULL as period_end");
        }

        if ($queries === []) {
            return $this->emptyBillingHistory();
        }

        $union = array_shift($queries);
        foreach ($queries as $query) {
            $union->unionAll($query);
        }

        return DB::query()
            ->fromSub($union, 'billing_history')
            ->orderByDesc('paid_at')
            ->orderByDesc('source_id')
            ->paginate(10, ['*'], 'billing_page');
    }

    private function emptyBillingHistory(): LengthAwarePaginator
    {
        return new LengthAwarePaginator(collect(), 0, 10, LengthAwarePaginator::resolveCurrentPage('billing_page'), [
            'path' => request()->url(),
            'pageName' => 'billing_page',
        ]);
    }

    /** @return array<int,array{description:string,quantity:int|string,amount:float}> */
    private function receiptItemsFromCheckout(AgentSubscriptionCheckout $checkout, array $snapshot, array $meta): array
    {
        $topup = is_array($meta['unit_capacity_topup'] ?? null) ? $meta['unit_capacity_topup'] : [];
        if (($meta['purchase_type'] ?? null) === 'unit_capacity_topup') {
            return [[
                'description' => 'Additional unit capacity',
                'quantity' => (int) ($topup['additional_units'] ?? 0),
                'amount' => (float) $checkout->amount,
            ]];
        }

        $items = [];
        $base = (float) ($snapshot['base_monthly'] ?? 0);
        $extra = (float) ($snapshot['extra_monthly'] ?? 0);
        $annual = $checkout->billing_term === 'annual';
        $termMonths = $annual ? 10 : 1;
        $baseAmount = $annual
            ? (float) ($checkout->package?->annual_price_ksh ?? max(0, (float) ($snapshot['annual_total'] ?? 0) - ($extra * 10)))
            : $base;
        if ($baseAmount > 0) {
            $items[] = ['description' => ($checkout->package?->name ?? \App\Support\Property\PlatformWebsiteContent::brandNameForCurrentSite()).' subscription ('.$checkout->billing_term.')', 'quantity' => 1, 'amount' => $baseAmount];
        }
        if ($extra > 0) {
            $items[] = ['description' => 'Additional units', 'quantity' => (int) ($snapshot['extra_units'] ?? 0), 'amount' => $extra * $termMonths];
        }
        $onboarding = (float) ($snapshot['onboarding'] ?? 0);
        if ($onboarding > 0) {
            $items[] = ['description' => 'One-time onboarding', 'quantity' => 1, 'amount' => $onboarding];
        }

        return $items !== [] ? $items : [['description' => \App\Support\Property\PlatformWebsiteContent::brandNameForCurrentSite().' subscription payment', 'quantity' => 1, 'amount' => (float) $checkout->amount]];
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();
        $emailChanged = mb_strtolower(trim((string) $validated['email'])) !== mb_strtolower(trim((string) $user->email));
        if ($emailChanged) {
            $request->validate([
                'current_password' => ['required', 'current_password'],
            ], [
                'current_password.required' => 'Enter your current password to change your email address.',
            ]);
        }

        $user->fill(collect($validated)->except(['profile_photo', 'remove_profile_photo'])->all());

        $previousPhotoPath = filled($user->profile_photo_path) ? (string) $user->profile_photo_path : null;

        if ($request->boolean('remove_profile_photo') && $previousPhotoPath !== null) {
            $user->profile_photo_path = null;
        }

        if ($request->hasFile('profile_photo')) {
            try {
                $storedPhotoPath = $request->file('profile_photo')->store('profile-photos', 'public');
            } catch (\Throwable $exception) {
                report($exception);

                return back()->withErrors(['profile_photo' => 'The profile image could not be saved. Check storage permissions and try again.'])->withInput();
            }

            if (! is_string($storedPhotoPath) || trim($storedPhotoPath) === '') {
                return back()->withErrors(['profile_photo' => 'The profile image could not be saved. Check storage permissions and try again.'])->withInput();
            }

            $user->profile_photo_path = $storedPhotoPath;
        }

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        if ($previousPhotoPath !== null && $previousPhotoPath !== $user->profile_photo_path) {
            Storage::disk('public')->delete($previousPhotoPath);
        }

        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        if (filled($user->profile_photo_path)) {
            Storage::disk('public')->delete((string) $user->profile_photo_path);
        }

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }

    public function removeDevice(Request $request, string $sessionId): RedirectResponse
    {
        if (! Schema::hasTable('sessions')) {
            return Redirect::route('profile.edit')->with('status', 'device-unavailable');
        }

        $userId = $request->user()->getAuthIdentifier();
        $currentSessionId = $request->session()->getId();

        if ($sessionId === $currentSessionId) {
            return Redirect::route('profile.edit')->with('status', 'device-current');
        }

        DB::table('sessions')
            ->where('id', $sessionId)
            ->where('user_id', $userId)
            ->delete();

        return Redirect::route('profile.edit')->with('status', 'device-removed');
    }

    public function removeOtherDevices(Request $request): RedirectResponse
    {
        if (! Schema::hasTable('sessions')) {
            return Redirect::route('profile.edit')->with('status', 'device-unavailable');
        }

        $userId = $request->user()->getAuthIdentifier();
        $currentSessionId = $request->session()->getId();

        DB::table('sessions')
            ->where('user_id', $userId)
            ->where('id', '!=', $currentSessionId)
            ->delete();

        return Redirect::route('profile.edit')->with('status', 'devices-cleared');
    }

    private function resolveRoleLabel(Model $user): string
    {
        if ((bool) ($user->is_super_admin ?? false)) {
            return 'Super Administrator';
        }

        return $this->resolvePropertyRoleLabel($user);
    }

    private function resolvePropertyRoleLabel(Model $user): string
    {
        $role = trim((string) ($user->property_portal_role ?? ''));
        if ($role === 'agent' && method_exists($user, 'isSelfManagedLandlordWorkspace') && $user->isSelfManagedLandlordWorkspace()) {
            return 'Self-managed Landlord';
        }

        if (! in_array($role, ['agent', 'landlord', 'tenant'], true)) {
            try {
                if (method_exists($user, 'pmTenantProfile') && $user->pmTenantProfile()->exists()) {
                    $role = 'tenant';
                } elseif (method_exists($user, 'landlordProperties') && $user->landlordProperties()->exists()) {
                    $role = 'landlord';
                } else {
                    $role = 'agent';
                }
            } catch (\Throwable) {
                $role = 'agent';
            }
        }

        if ($role === 'agent' && Schema::hasTable('pm_roles') && method_exists($user, 'pmRoles')) {
            $named = $user->pmRoles()->orderBy('pm_roles.id')->value('name');
            if (filled($named)) {
                return (string) $named;
            }
        }

        if ($role === '') {
            return 'User';
        }

        return 'Property '.Str::title(str_replace('_', ' ', $role));
    }
}
