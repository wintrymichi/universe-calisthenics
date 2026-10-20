<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Anteprima: l'amministratore naviga il sito vedendo le bozze al posto delle versioni pubblicate.
 * Vale solo nella sua sessione; i visitatori continuano a vedere il sito pubblicato.
 */
class PreviewController extends Controller
{
    public function start(Request $request): RedirectResponse
    {
        $request->session()->put('content_preview', true);

        return redirect()->to(self::localPath($request->input('to')) ?? '/');
    }

    public function stop(Request $request): RedirectResponse
    {
        $request->session()->forget('content_preview');

        return redirect()->to(self::localPath($request->input('back')) ?? route('admin.dashboard'));
    }

    /**
     * Solo percorsi di questo sito: niente redirect verso indirizzi esterni.
     */
    public static function localPath(mixed $path): ?string
    {
        return is_string($path) && preg_match('#^/(?![/\\\\])[A-Za-z0-9/_\-\#.?=&%]*$#', $path) ? $path : null;
    }
}
