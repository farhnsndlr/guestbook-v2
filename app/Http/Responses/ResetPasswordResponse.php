<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\PasswordResetResponse as PasswordResetResponseContract;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

class ResetPasswordResponse implements PasswordResetResponseContract
{
    public function __construct(private readonly string $status) {}

    public function toResponse($request): Response
    {
        assert($request instanceof Request);

        if ($request->wantsJson()) {
            return new JsonResponse(['message' => trans($this->status)]);
        }

        return redirect()->route('password.reset', [
            'token' => $request->string('token')->toString(),
            'email' => $request->string(Fortify::email())->toString(),
        ])->with('status', trans($this->status));
    }
}
