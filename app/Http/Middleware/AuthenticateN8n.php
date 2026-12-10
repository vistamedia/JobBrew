<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets through only the requests that carry the n8n Bearer token (N8N_API_TOKEN).
 * Without a configured token, the API refuses everything.
 */
final class AuthenticateN8n
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('services.n8n.api_token');
        $given = (string) $request->bearerToken();

        if ($expected === '' || $given === '' || ! hash_equals($expected, $given)) {
            return response()->json(['message' => 'Jeton d\'accès absent ou invalide.'], Response::HTTP_UNAUTHORIZED, [
                'WWW-Authenticate' => 'Bearer',
            ]);
        }

        return $next($request);
    }
}
