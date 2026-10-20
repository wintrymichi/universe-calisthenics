<?php

namespace App\Http\Controllers\Site;

use App\Content\ContentRepository;
use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function __invoke(ContentRepository $content): Response
    {
        $urls = array_map(
            fn (string $slug) => $slug === 'home' ? url('/') : url('/'.$slug),
            $content->publishedSlugs(),
        );

        return response()
            ->view('site.sitemap', ['urls' => $urls])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
