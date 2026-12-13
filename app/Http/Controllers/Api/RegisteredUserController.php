<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class RegisteredUserController extends Controller
{
    /**
     * Crea la cuenta y deja al usuario con la sesión iniciada.
     */
    public function store(RegisterRequest $request): JsonResponse
    {
        abort_unless($request->hasSession(), Response::HTTP_BAD_REQUEST, 'El registro solo está disponible desde el frontend.');

        $user = User::create($request->validated());

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return (new UserResource($user))->response()->setStatusCode(Response::HTTP_CREATED);
    }
}
