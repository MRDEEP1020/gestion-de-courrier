<?php

namespace App\Http\Responses;

use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse;

// Répond « jeton invalide » dans tous les cas, pour ne pas révéler si un e-mail existe.
class ReinitialisationRefusee implements FailedPasswordResetResponse
{
    public function __construct(protected string $status) {}

    public function toResponse($request)
    {
        $message = trans($this->status === Password::INVALID_USER ? Password::INVALID_TOKEN : $this->status);

        if ($request->wantsJson()) {
            throw ValidationException::withMessages(['email' => [$message]]);
        }

        return back()
            ->withInput($request->only('email'))
            ->withErrors(['email' => $message]);
    }
}
