<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SetupGuardMiddleware
{
    /**
     * Block destructive setup, backup, migration, and log routes unless explicitly
     * enabled via environment configuration and authenticated with a secret token.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $enabled = filter_var(env('SETUP_ROUTES_ENABLED', false), FILTER_VALIDATE_BOOLEAN);
        $expectedToken = (string) env('SETUP_SECRET_TOKEN', '');

        if (!$enabled || strlen($expectedToken) < 16) {
            abort(403, 'Setup and maintenance routes are disabled.');
        }

        $providedToken = (string) ($request->header('X-Setup-Token') ?? $request->query('setup_token', ''));

        if ($providedToken === '' || !hash_equals($expectedToken, $providedToken)) {
            abort(403, 'Unauthorized setup access.');
        }

        return $next($request);
    }
}
