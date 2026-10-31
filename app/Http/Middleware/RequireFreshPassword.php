<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

class RequireFreshPassword
{
    public function handle(Request $request, Closure $next): Response
    {
        $confirmedAt = (int) $request->session()->get('auth.password_confirmed_at', 0);
        if ($confirmedAt < now()->subMinutes(5)->timestamp) {
            $validator = Validator::make($request->all(), [
                'current_password' => ['required', 'current_password'],
            ], [
                'current_password.required' => 'Confirm your current password before changing payout details or requesting a remittance.',
            ]);

            if ($validator->fails()) {
                return back()->withErrors($validator)->withInput($request->except('current_password'));
            }

            $request->session()->put('auth.password_confirmed_at', now()->timestamp);
        }

        return $next($request);
    }
}
