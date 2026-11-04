<?php

namespace App\Http\Middleware;

use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession as BaseStartSession;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chi visita il sito pubblico senza aver fatto l'accesso non riceve cookie e non lascia
 * una sessione nel database (con IP e browser): la sessione serve solo per accedere,
 * per l'area clienti, per il pannello e per l'anteprima delle bozze.
 * Anche il modulo di contatto (contact.send) funziona senza sessione: non ha token CSRF e mostra
 * gli errori rispondendo con la pagina stessa (vedi ContactMessageController).
 */
class StartSession extends BaseStartSession
{
    private const PUBLIC_ROUTES = ['home', 'page', 'sitemap', 'contact.send'];

    protected function addCookieToResponse(Response $response, Session $session)
    {
        if ($this->keepsSession(request())) {
            parent::addCookieToResponse($response, $session);
        }
    }

    protected function saveSession($request)
    {
        if ($this->keepsSession($request)) {
            parent::saveSession($request);
        }
    }

    private function keepsSession(Request $request): bool
    {
        return ! $request->route()?->named(...self::PUBLIC_ROUTES)
            || $request->cookies->has($this->manager->getSessionConfig()['cookie']);
    }
}
