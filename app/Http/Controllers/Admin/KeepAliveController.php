<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

/**
 * Il pannello lo chiama mentre si scrive in un modulo, al massimo ogni 5 minuti: la richiesta
 * conta come attività, così la sessione non scade a metà di una modifica lunga.
 */
class KeepAliveController extends Controller
{
    public function __invoke(): Response
    {
        return response()->noContent();
    }
}
