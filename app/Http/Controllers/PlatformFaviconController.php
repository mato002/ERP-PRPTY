<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class PlatformFaviconController
{
    public function __invoke(Request $request): Response
    {
        $brand = trim((string) $request->query('brand', config('app.name', 'Property')));
        $words = preg_split('/\s+/u', $brand, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $mark = collect(array_slice($words, 0, 2))
            ->map(fn (string $word): string => mb_substr($word, 0, 1))
            ->implode('');
        $mark = mb_strtoupper($mark !== '' ? $mark : 'P');
        $mark = htmlspecialchars($mark, ENT_QUOTES | ENT_XML1, 'UTF-8');

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64">'
            .'<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1">'
            .'<stop stop-color="#0b9870"/><stop offset="1" stop-color="#075b49"/>'
            .'</linearGradient></defs><rect width="64" height="64" rx="18" fill="url(#g)"/>'
            .'<text x="32" y="42" text-anchor="middle" fill="#fff" '
            .'font-family="Arial,sans-serif" font-size="'.($mark === 'P' ? '34' : '27').'" font-weight="700">'
            .$mark.'</text></svg>';

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
