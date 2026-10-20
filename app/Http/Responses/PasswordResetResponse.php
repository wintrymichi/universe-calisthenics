<?php

namespace App\Http\Responses;

use Laravel\Fortify\Contracts\PasswordResetResponse as PasswordResetResponseContract;

class PasswordResetResponse implements PasswordResetResponseContract
{
    public function __construct(protected string $status = '') {}

    public function toResponse($request)
    {
        return redirect()->route('login')->with('status', 'Password aggiornata. Ora puoi accedere.');
    }
}
