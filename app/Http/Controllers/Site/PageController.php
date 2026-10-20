<?php

namespace App\Http\Controllers\Site;

use App\Content\ContentRepository;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

class PageController extends Controller
{
    public function __construct(private ContentRepository $content) {}

    public function home(): Response
    {
        return $this->render('home');
    }

    public function show(string $slug): Response|RedirectResponse
    {
        if ($slug === 'home') {
            return redirect('/', 301);
        }

        return $this->render($slug);
    }

    private function render(string $slug): Response
    {
        $page = $this->content->page($slug);
        abort_if($page === null, 404);

        $response = response()->view('site.page', [
            'slug' => $slug,
            'meta' => (array) ($page['meta'] ?? []),
            'sections' => array_filter((array) ($page['sections'] ?? []), fn ($section) => is_array($section) && isset($section['type'])),
        ]);

        // In anteprima si vedono bozze: niente cache e niente indicizzazione.
        if ($this->content->previewing()) {
            $response->headers->set('Cache-Control', 'no-store, private');
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
