<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SwaggerMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse)  $next
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */
    public function handle(Request $request, Closure $next)
    {
        if (!filter_var(env("SWAGGER_ENABLED", false), FILTER_VALIDATE_BOOLEAN)) {
            return redirect("/");
        }

        $autoLogin = filter_var(env("SwaggerAutoLogin", false), FILTER_VALIDATE_BOOLEAN)
            && app()->environment('local');

        if ($request->session()->get("swagger_authenticated") !== true && !$autoLogin) {
            return redirect()->route("login.view");
        }

        return $next($request);
    }
}
