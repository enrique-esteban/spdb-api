<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Sesión con cookie para el frontend (Sanctum en modo SPA): solo funciona en peticiones
 * que llegan desde un dominio de SANCTUM_STATEFUL_DOMAINS, que son las que tienen sesión.
 */
class AuthenticatedSessionController extends Controller
{
    /**
     * Inicia sesión y renueva el identificador de sesión para evitar la fijación de sesión.
     */
    public function store(LoginRequest $request): UserResource
    {
        abort_unless($request->hasSession(), Response::HTTP_BAD_REQUEST, 'El inicio de sesión solo está disponible desde el frontend.');

        $credentials = $request->safe()->only(['email', 'password']);

        if (! Auth::guard('web')->attempt($credentials, $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        $request->session()->regenerate();

        return new UserResource($request->user());
    }

    /**
     * Cierra la sesión e invalida tanto la sesión como el token CSRF.
     */
    public function destroy(Request $request): Response
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
