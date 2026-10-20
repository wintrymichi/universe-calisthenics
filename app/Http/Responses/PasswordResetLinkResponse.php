<?php

namespace App\Http\Responses;

use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;

/**
 * Stessa risposta che l'indirizzo esista o no, così non si scopre chi è registrato.
 */
class PasswordResetLinkResponse implements FailedPasswordResetLinkRequestResponse, SuccessfulPasswordResetLinkRequestResponse
{
    public function __construct(protected string $status = '') {}

    public function toResponse($request)
    {
        $minutes = config('auth.passwords.users.expire');

        return back()->with('status', 'Se l\'indirizzo è registrato, riceverai un\'email con il link per scegliere una nuova password. Il link vale '.$minutes.' minuti.');
    }
}
