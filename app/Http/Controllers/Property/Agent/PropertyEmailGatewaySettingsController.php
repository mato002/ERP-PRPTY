<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\PropertyPortalSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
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
}
