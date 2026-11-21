<?php

namespace App\Http\Controllers\Property\Tenant;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TenantWorkspaceFormController extends Controller
{
    private const FORMS = [
        'tenant-email-receipts',
    ];

    public function show(string $form): RedirectResponse
    {
        if (! in_array($form, self::FORMS, true)) {
            abort(404);
        }
        return redirect()->route('property.tenant.payments.receipts')
            ->with('info', 'Download each available receipt from the receipts list. Emailing a receipt batch is not available.');
    }

    public function store(Request $request, string $form): RedirectResponse
    {
        if (! in_array($form, self::FORMS, true)) {
            abort(404);
        }

        return redirect()
            ->route('property.tenant.payments.receipts')
            ->with('info', 'No email request was submitted. Download available receipts from the list.');
    }
}
