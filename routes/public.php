<?php

use App\Http\Controllers\Site\ContactMessageController;
use App\Http\Controllers\Site\PageController;
use App\Http\Controllers\Site\SitemapController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PageController::class, 'home'])->name('home');
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');

// Le pagine create dal pannello. Registrata per ultima: gli indirizzi riservati sono elencati in App\Content\Documents.
Route::get('/{slug}', [PageController::class, 'show'])
    ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
    ->name('page');

// Modulo di contatto: si invia alla pagina stessa che lo mostra (la home è "/"). Senza sessione e senza
// token CSRF, come le pagine pubbliche: vedi ContactMessageController.
Route::post('/{slug?}', [ContactMessageController::class, 'store'])
    ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
    ->name('contact.send');
