<?php

namespace App\Support\Property;

use App\Models\PmMessageLog;
use Illuminate\Support\Facades\Auth;

final class PropertySessionActivity
{
    public const SESSION_KEY = 'property.active_since';

    public static function activeSince(): int
    {
        $request = request();
        if ($request->hasSession()) {
            $knownStart = (int) $request->session()->get(self::SESSION_KEY, 0);
            if ($knownStart > 0) {
                return $knownStart;
            }
        }

        $user = Auth::user();
        $startedAt = null;
        if ($user) {
            try {
                $loginAt = PmMessageLog::query()
                    ->where('user_id', (int) $user->id)
                    ->where('subject', '[LOGIN] Staff login successful')
                    ->where('delivery_status', 'sent')
                    ->latest('sent_at')
                    ->value('sent_at');
                $startedAt = $loginAt ? strtotime((string) $loginAt) : null;
            } catch (\Throwable) {
                $startedAt = null;
            }
        }

        $startedAt = $startedAt && $startedAt > 0 ? $startedAt : now()->timestamp;
        if ($request->hasSession()) {
            $request->session()->put(self::SESSION_KEY, $startedAt);
        }

        return $startedAt;
    }
}
