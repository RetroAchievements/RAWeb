<?php

declare(strict_types=1);

namespace App\Connect\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Allow the RA team's own browser-based tools, such as AutoCR, to read Connect API responses.
 */
class AllowFirstPartyOrigins
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Access-Control-Allow-Origin varies by request origin. Caches must key on Origin.
        $response->headers->set('Vary', 'Origin', false);

        $origin = $request->header('Origin');
        if (in_array($origin, config('connect.first_party_origins'), true)) {
            $response->headers->set('Access-Control-Allow-Origin', $origin);
        }

        return $response;
    }
}
