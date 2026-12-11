<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class SwaggerLoginController extends Controller
{
    public function login(Request $request)
    {
        if (!filter_var(env('SWAGGER_ENABLED', false), FILTER_VALIDATE_BOOLEAN)) {
            abort(404);
        }

        return view("swagger-login");
    }

    public function passUser(Request $request)
    {
        if (!filter_var(env('SWAGGER_ENABLED', false), FILTER_VALIDATE_BOOLEAN)) {
            abort(404);
        }

        $expectedEmail = (string) env('SWAGGER_LOGIN_EMAIL', '');
        $expectedPassword = (string) env('SWAGGER_LOGIN_PASSWORD', '');

        if ($expectedEmail === '' || $expectedPassword === '') {
            return response()->json([
                "message" => "Swagger login credentials are not configured."
            ], 503);
        }

        $emailInput = (string) $request->input('email', '');
        $passwordInput = (string) $request->input('password', '');

        if (hash_equals($expectedEmail, $emailInput) && hash_equals($expectedPassword, $passwordInput)) {
            $request->session()->regenerate();
            $request->session()->put('swagger_authenticated', true);
            return redirect("/api/documentation");
        }

        return response()->json([
            "message" => "Invalid Credentials"
        ], 422);
    }
}
