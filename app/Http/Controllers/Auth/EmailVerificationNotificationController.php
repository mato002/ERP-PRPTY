<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class EmailVerificationNotificationController extends Controller
{
    /**
     * Send a new email verification notification.
     */
    public function store(Request $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->intended(route('dashboard', absolute: false));
        }

        try {
            $request->user()->sendEmailVerificationNotification();
        } catch (Throwable $exception) {
            Log::error('Email verification notification could not be sent.', [
                'user_id' => (int) $request->user()->id,
                'exception' => $exception->getMessage(),
            ]);

            return back()->withErrors([
                'email' => 'We could not send the verification email right now. Please try again later or contact support.',
            ]);
        }

        return back()->with('status', 'verification-link-sent');
    }
}
