<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCommerceApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('commerce.api_token', '');
        $provided = $request->bearerToken();

        if ($expected === '' || ! is_string($provided) || $provided === '' || ! hash_equals($expected, $provided)) {
            return response()->json([
                'ok' => false,
                'error' => 'Unauthorized',
            ], 401);
        }

        return $next($request);
    }
}
