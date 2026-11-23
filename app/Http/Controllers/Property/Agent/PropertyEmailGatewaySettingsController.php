<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\PropertyPortalSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

final class PropertyEmailGatewaySettingsController extends Controller
{
    public function index(): View
    {
        return property_view('property.agent.settings.email', [
            'settings' => [
                'host' => PropertyPortalSetting::getWorkspaceValue('email_smtp_host', ''),
                'port' => PropertyPortalSetting::getWorkspaceValue('email_smtp_port', '587'),
                'encryption' => PropertyPortalSetting::getWorkspaceValue('email_smtp_encryption', 'tls'),
                'username' => PropertyPortalSetting::getWorkspaceValue('email_smtp_username', ''),
                'from_address' => PropertyPortalSetting::getWorkspaceValue('email_from_address', ''),
                'from_name' => PropertyPortalSetting::getWorkspaceValue('email_from_name', ''),
                'has_password' => filled(PropertyPortalSetting::getWorkspaceValue('email_smtp_password', '')),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'host' => ['nullable', 'string', 'max:255'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'encryption' => ['nullable', 'in:tls,ssl,none'],
            'username' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:2000'],
            'from_address' => ['nullable', 'email', 'max:255'],
            'from_name' => ['nullable', 'string', 'max:255'],
        ]);

        foreach (['host' => 'email_smtp_host', 'port' => 'email_smtp_port', 'encryption' => 'email_smtp_encryption', 'username' => 'email_smtp_username', 'from_address' => 'email_from_address', 'from_name' => 'email_from_name'] as $field => $key) {
            PropertyPortalSetting::setWorkspaceValue($key, (string) ($data[$field] ?? ''));
        }
        if (filled($data['password'] ?? null)) {
            PropertyPortalSetting::setWorkspaceValue('email_smtp_password', Crypt::encryptString($data['password']));
        }

        return back()->with('success', 'Agency email gateway settings saved.');
    }

    public function test(Request $request): RedirectResponse
    {
        $data = $request->validate(['test_email' => ['required', 'email', 'max:255']]);
        $get = static fn (string $key, ?string $default = null): ?string => PropertyPortalSetting::getWorkspaceValue($key, $default);
        $password = (string) ($get('email_smtp_password', '') ?? '');
        if ($password !== '') { try { $password = Crypt::decryptString($password); } catch (\Throwable) {} }
        try {
            $mailer = Mail::build([
                'transport' => 'smtp', 'host' => $get('email_smtp_host', config('mail.mailers.smtp.host')),
                'port' => (int) $get('email_smtp_port', (string) config('mail.mailers.smtp.port', 587)),
                'encryption' => ($get('email_smtp_encryption', 'tls') ?: null),
                'username' => $get('email_smtp_username', config('mail.mailers.smtp.username')),
                'password' => $password ?: config('mail.mailers.smtp.password'), 'timeout' => 15,
            ]);
            $from = $get('email_from_address', config('mail.from.address'));
            $name = $get('email_from_name', config('mail.from.name'));
            $mailer->raw('This is a test message from your agency property-management workspace.', function ($mail) use ($data, $from, $name): void {
                $mail->to($data['test_email'])->subject('Agency email delivery test');
                if (filter_var($from, FILTER_VALIDATE_EMAIL)) $mail->from($from, $name ?: null);
            });
            $profile = json_decode((string) PropertyPortalSetting::getWorkspaceValue('agency_onboarding_profile_json', '{}'), true) ?: [];
            $profile['email_tested_at'] = now()->toIso8601String();
            PropertyPortalSetting::setWorkspaceValue('agency_onboarding_profile_json', json_encode($profile, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            return back()->with('success', 'Test email accepted by the SMTP server. Check the recipient inbox and spam folder.');
        } catch (\Throwable $e) {
            return back()->withErrors(['test_email' => 'Email test failed: '.$e->getMessage()])->withInput();
        }
    }
}
