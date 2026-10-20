<?php

namespace App\Http\Responses;

use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse as FailedPasswordResetResponseContract;

class FailedPasswordResetResponse implements FailedPasswordResetResponseContract
{
    public function __construct(protected string $status = '') {}

    public function toResponse($request)
    {
        throw ValidationException::withMessages([
            'email' => 'Il link non è valido o è scaduto. Chiedine uno nuovo.',
        ]);
    }
}
