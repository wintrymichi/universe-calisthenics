<?php

namespace App\Http\Controllers\Site;

use App\Content\ContentRepository;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

class PageController extends Controller
{
    // Il ContentRepository si chiede a ogni richiesta (non nel costruttore): vale per l'utente
    // della richiesta corrente, che decide se si vedono le bozze dell'anteprima.

    public function home(ContentRepository $content): Response
    {
        return $this->render($content, 'home');
    }

    public function show(ContentRepository $content, string $slug): Response|RedirectResponse
    {
        if ($slug === 'home') {
            return redirect('/', 301);
        }

        return $this->render($content, $slug);
    }

    /**
     * La pagina pubblicata (o la bozza, in anteprima). Il modulo di contatto la usa anche per
     * mostrare di nuovo la pagina con gli errori, con lo stato 422.
     */
    public function render(ContentRepository $content, string $slug, int $status = 200): Response
    {
        $page = $content->page($slug);
        abort_if($page === null, 404);

        $response = response()->view('site.page', [
            'slug' => $slug,
            'meta' => (array) ($page['meta'] ?? []),
            'sections' => array_filter((array) ($page['sections'] ?? []), fn ($section) => is_array($section) && isset($section['type'])),
        ], $status);

        // In anteprima si vedono bozze: niente cache e niente indicizzazione.
        if ($content->previewing()) {
            $response->headers->set('Cache-Control', 'no-store, private');
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
