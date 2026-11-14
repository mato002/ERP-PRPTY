<?php

namespace App\Http\Middleware;

use App\Support\Property\OperatingRegion;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApplyPropertyTimezone
{
    public function handle(Request $request, Closure $next): Response
    {
        $previous = date_default_timezone_get();
        $previousConfigTimezone = (string) config('app.timezone', $previous);
        $timezone = OperatingRegion::timezone();
        date_default_timezone_set($timezone);
        config(['app.timezone' => $timezone]);

        try {
            return $next($request);
        } finally {
            date_default_timezone_set($previous);
            config(['app.timezone' => $previousConfigTimezone]);
        }
    }
}
