<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\AuthenticatorMfaService;
use App\Services\Property\LoginActivityLogger;
use chillerlan\QRCode\QRCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MfaController extends Controller
{
    public function challenge(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('mfa_pending_user_id')) {
            return redirect()->route('login');
        }

        return view('auth.mfa-challenge');
    }

    public function verifyChallenge(Request $request, AuthenticatorMfaService $mfa): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:30']]);
        $user = User::find((int) $request->session()->get('mfa_pending_user_id'));
        if (! $user || ! $user->mfa_enabled_at) {
            $request->session()->forget(['mfa_pending_user_id', 'mfa_pending_remember']);
            return redirect()->route('login')->withErrors(['email' => 'Please sign in again.']);
        }

        $secret = $mfa->secretFor($user);
        $valid = $secret && $mfa->verify($secret, $data['code']);
        if (! $valid) {
            $valid = $mfa->consumeRecoveryCode($user, $data['code']);
        }
        if (! $valid) {
            app(LoginActivityLogger::class)->log((int) $user->id, 'failed', 'MFA sign-in verification failed', (string) $user->email, [
                'ip' => (string) $request->ip(),
                'user_agent' => (string) $request->userAgent(),
            ]);
            throw ValidationException::withMessages(['code' => 'That authenticator or recovery code is invalid.']);
        }

        Auth::login($user, (bool) $request->session()->pull('mfa_pending_remember', false));
        $request->session()->forget('mfa_pending_user_id');
        $request->session()->regenerate();
        $this->markVerified($request, $user);
        app(LoginActivityLogger::class)->log((int) $user->id, 'sent', 'MFA sign-in verified', (string) $user->email, [
            'portal' => (string) ($user->property_portal_role ?? 'staff'),
            'ip' => (string) $request->ip(),
            'user_agent' => (string) $request->userAgent(),
        ]);

        return redirect()->to((string) $request->session()->pull('mfa_pending_destination', route('dashboard', absolute: false)));
    }

    public function setup(Request $request, AuthenticatorMfaService $mfa): View|RedirectResponse
    {
        $user = $request->user();
        if (! $user) {
            return redirect()->route('login');
        }

        $enabled = (bool) $user->mfa_enabled_at;
        if ($enabled) {
            $secret = null;
        } else {
            $secret = $request->session()->get('mfa_setup_secret');
            if (! $secret) {
                $secret = $mfa->newSecret();
                $request->session()->put('mfa_setup_secret', Crypt::encryptString($secret));
            } else {
                $secret = Crypt::decryptString($secret);
            }
        }

        $provisioningUri = $secret ? $mfa->provisioningUri($user, $secret) : null;

        return view('auth.mfa-setup', [
            'user' => $user,
            'secret' => $secret,
            'provisioningUri' => $provisioningUri,
            'provisioningQrCode' => $provisioningUri ? (new QRCode())->render($provisioningUri) : null,
            'enabled' => $enabled,
        ]);
    }

    public function enable(Request $request, AuthenticatorMfaService $mfa): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'code' => ['required', 'digits:6'],
        ]);
        $encrypted = $request->session()->get('mfa_setup_secret');
        if (! $encrypted) {
            return redirect()->route('security.mfa.setup')->withErrors(['code' => 'Start setup again and scan the new QR URI.']);
        }
        $secret = Crypt::decryptString($encrypted);
        if (! $mfa->verify($secret, $data['code'])) {
            throw ValidationException::withMessages(['code' => 'The code did not match. Check your device clock and try again.']);
        }

        $codes = $mfa->enable($request->user(), $secret);
        $request->session()->forget('mfa_setup_secret');
        $this->markVerified($request, $request->user());

        return redirect()->route('security.mfa.recovery')->with('recovery_codes', $codes);
    }

    public function reauthenticate(): View
    {
        return view('auth.mfa-reauthenticate');
    }

    public function verifyReauthentication(Request $request, AuthenticatorMfaService $mfa): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:30']]);
        $user = $request->user();
        $secret = $user ? $mfa->secretFor($user) : null;
        $valid = $secret && $mfa->verify($secret, $data['code']);
        if (! $valid && $user) {
            $valid = $mfa->consumeRecoveryCode($user, $data['code']);
        }
        if (! $valid) {
            throw ValidationException::withMessages(['code' => 'That authenticator or recovery code is invalid.']);
        }

        $this->markVerified($request, $user);
        app(LoginActivityLogger::class)->log((int) $user->id, 'sent', 'Super administrator MFA re-verified', (string) $user->email, [
            'portal' => 'staff',
            'ip' => (string) $request->ip(),
            'user_agent' => (string) $request->userAgent(),
        ]);
        return redirect()->to(route('dashboard', absolute: false));
    }

    public function recovery(Request $request): View
    {
        $codes = $request->session()->get('recovery_codes', []);
        if ($codes !== []) {
            $request->session()->keep('recovery_codes');
        }

        return view('auth.mfa-recovery', ['codes' => $codes]);
    }

    public function finishSetup(Request $request): RedirectResponse
    {
        $request->session()->forget('recovery_codes');

        return redirect()->to(route('dashboard', absolute: false));
    }

    public function regenerateRecovery(Request $request, AuthenticatorMfaService $mfa): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'code' => ['required', 'digits:6'],
        ]);
        $secret = $mfa->secretFor($request->user());
        if (! $secret || ! $mfa->verify($secret, $data['code'])) {
            throw ValidationException::withMessages(['code' => 'Enter a valid current authenticator code.']);
        }
        return redirect()->route('security.mfa.recovery')->with('recovery_codes', $mfa->regenerateRecoveryCodes($request->user()));
    }

    public function disable(Request $request, AuthenticatorMfaService $mfa): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'code' => ['required', 'digits:6'],
        ]);
        $user = $request->user();
        $secret = $mfa->secretFor($user);
        if (! $secret || ! $mfa->verify($secret, $data['code'])) {
            throw ValidationException::withMessages(['code' => 'Enter a valid current authenticator code.']);
        }
        if ($user->is_super_admin ?? false) {
            throw ValidationException::withMessages(['code' => 'Super administrator MFA is mandatory and cannot be disabled.']);
        }

        $user->forceFill(['mfa_secret' => null, 'mfa_enabled_at' => null, 'mfa_recovery_codes' => null])->save();
        $request->session()->forget(['mfa_verified_user_id', 'mfa_verified_at']);
        return back()->with('status', 'mfa-disabled');
    }

    private function markVerified(Request $request, User $user): void
    {
        $request->session()->put([
            'mfa_verified_user_id' => (int) $user->id,
            'mfa_verified_at' => now()->timestamp,
        ]);
    }
}
