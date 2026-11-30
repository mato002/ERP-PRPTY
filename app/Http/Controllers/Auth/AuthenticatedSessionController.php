<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\Property\LoginActivityLogger;
use App\Support\Auth\StaffModuleRedirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        try {
            $request->authenticate();
        } catch (ValidationException $e) {
            app(LoginActivityLogger::class)->log(
                null,
                'failed',
                'Staff login failed',
                (string) $request->input('email'),
                [
                    'portal' => 'staff',
                    'ip' => (string) $request->ip(),
                    'user_agent' => (string) $request->userAgent(),
                ]
            );
            throw $e;
        }
        $user = $request->user();
        app(LoginActivityLogger::class)->log(
            (int) $user->id,
            $user->mfa_enabled_at ? 'pending' : 'sent',
            $user->mfa_enabled_at ? 'Staff credentials accepted; MFA pending' : 'Staff login successful',
            (string) $user->email,
            [
                'portal' => 'staff',
                'ip' => (string) $request->ip(),
                'user_agent' => (string) $request->userAgent(),
            ]
        );

        // Route approved staff into the Property workspace.
        $approvedModules = StaffModuleRedirect::approvedModules($user);

        // Ensure users don't keep a stale intended redirect from a prior session.
        $request->session()->forget('url.intended');

        if (count($approvedModules) === 0) {
            app(LoginActivityLogger::class)->log(
                (int) $user->id,
                'failed',
                'Staff login blocked (module not approved)',
                (string) $user->email,
                [
                    'portal' => 'staff',
                    'ip' => (string) $request->ip(),
                ]
            );
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')
                ->withErrors([
                    'module' => 'Your account is not approved for Property access yet.',
                ])
                ->withInput($request->only('email'));
        }

        // Hold MFA-protected sign-ins outside the authenticated session until the
        // second factor has been verified.
        if ($user->mfa_enabled_at) {
            $remember = $request->boolean('remember');
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $request->session()->put([
                'mfa_pending_user_id' => (int) $user->id,
                'mfa_pending_remember' => $remember,
                'mfa_pending_destination' => count($approvedModules) > 1
                    ? route('choose_module', absolute: false)
                    : route('dashboard', absolute: false),
            ]);

            return redirect()->route('security.mfa.challenge');
        }

        $request->session()->regenerate();
        $request->session()->forget('active_system');
        $request->session()->forget('mfa_pending_user_id');

        if (count($approvedModules) === 1) {
            StaffModuleRedirect::rememberModule($request, $approvedModules[0]);

            return redirect()->route(StaffModuleRedirect::destinationRouteName($user, $approvedModules[0]));
        }

        return redirect()
            ->route('choose_module')
            ->withCookie(cookie()->forget(StaffModuleRedirect::PREFERRED_MODULE_COOKIE));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user) {
            $portal = in_array((string) ($user->property_portal_role ?? ''), ['tenant', 'landlord'], true)
                ? (string) $user->property_portal_role
                : 'staff';
            app(LoginActivityLogger::class)->log(
                (int) $user->id,
                'sent',
                'Logout',
                (string) $user->email,
                [
                    'portal' => $portal,
                    'ip' => (string) $request->ip(),
                ]
            );
        }
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect()
            ->route('login')
            ->withCookie(cookie()->forget(StaffModuleRedirect::PREFERRED_MODULE_COOKIE));
    }
}
