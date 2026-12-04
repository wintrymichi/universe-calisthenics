<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Services\Audit\AuditLogger;
use App\Services\Media\ImageProcessor;
use App\Services\Media\MediaUsage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MediaController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(): View
    {
        return view('admin.media.index', [
            'media' => Media::latest()->paginate(48),
        ]);
    }

    /**
     * Con JavaScript il pannello manda una foto per richiesta (vedi admin.js), quindi non c'è un
     * limite al numero di foto; senza JavaScript ne arrivano al massimo 20 insieme (il
     * max_file_uploads di PHP), purché in tutto stiano nel post_max_size del server.
     */
    public function store(Request $request, ImageProcessor $images): RedirectResponse|JsonResponse
    {
        $request->validate([
            'files' => ['required', 'array', 'max:20'],
            'files.*' => ImageProcessor::rules(true),
            'alt' => ['nullable', 'string', 'max:250'],
        ], [], ['files' => 'foto', 'files.*' => 'foto', 'alt' => 'descrizione']);

        $files = $request->file('files');

        foreach ($files as $file) {
            $images->store($file, $request->user(), (string) $request->input('alt', ''));
        }

        if ($request->expectsJson()) {
            return response()->json(['caricate' => count($files)]);
        }

        return redirect()->route('admin.media.index')
            ->with('status', count($files) === 1 ? 'Foto caricata.' : count($files).' foto caricate.');
    }

    public function edit(Media $media, MediaUsage $usage): View
    {
        return view('admin.media.edit', [
            'media' => $media,
            'usedIn' => $usage->entriesUsing($media),
        ]);
    }

    public function update(Request $request, Media $media): RedirectResponse
    {
        $data = $request->validate(['alt' => ['nullable', 'string', 'max:250']], [], ['alt' => 'descrizione']);

        $media->update(['alt' => trim((string) ($data['alt'] ?? ''))]);
        $this->audit->log('media.updated', $media, $media->original_name);

        return redirect()->route('admin.media.edit', $media)->with('status', 'Descrizione salvata.');
    }

    /**
     * Carica un file nuovo al posto di quello di una foto: dove la foto è usata compare quella nuova.
     */
    public function replace(Request $request, Media $media, ImageProcessor $images): RedirectResponse
    {
        $request->validate(['file' => ImageProcessor::rules(true)], [], ['file' => 'foto']);

        $images->replace($media, $request->file('file'), $request->user());

        return redirect()->route('admin.media.edit', $media)->with('status', 'Foto sostituita: ovunque sia usata, il sito mostra quella nuova.');
    }

    public function confirmDestroyAll(MediaUsage $usage): View
    {
        return view('admin.media.delete-all', [
            'count' => Media::count(),
            'usedIn' => $usage->entriesUsingAny(),
        ]);
    }

    /**
     * Elimina tutte le foto della libreria e le toglie da pagine, galleria, allenatori e bozze
     * (le versioni precedenti dei contenuti restano, senza foto).
     */
    public function destroyAll(Request $request, ImageProcessor $images, MediaUsage $usage): RedirectResponse
    {
        $request->validate(['conferma' => ['required', 'in:ELIMINA']], [
            'conferma.in' => 'Scrivi ELIMINA in maiuscolo per confermare.',
        ], ['conferma' => 'conferma']);

        $all = Media::all();
        $directories = $all->flatMap(fn (Media $media) => $images->directories($media))->unique()->values()->all();

        // Prima contenuti e righe, tutto o niente; i file solo dopo: se qualcosa si interrompe
        // restano al massimo file orfani, mai pagine che puntano a foto senza file.
        DB::transaction(function () use ($all, $usage) {
            $usage->removeFromContent($all->modelKeys());
            Media::query()->whereKey($all->modelKeys())->delete();
        });

        $images->deleteDirectories($directories);
        $count = $all->count();

        $this->audit->log('media.deleted_all', null, $count.' foto');

        return redirect()->route('admin.media.index')
            ->with('status', $count === 1 ? 'Eliminata 1 foto.' : 'Eliminate '.$count.' foto. Ora puoi caricarle di nuovo e sceglierle nelle pagine.');
    }

    public function destroy(Media $media, MediaUsage $usage, ImageProcessor $images): RedirectResponse
    {
        $usedIn = $usage->entriesUsing($media);

        if ($usedIn->isNotEmpty()) {
            return back()->withErrors([
                'media' => 'Questa foto è usata in: '.$usedIn->map->label()->implode(', ').'. Toglila da lì (e pubblica) prima di eliminarla.',
            ]);
        }

        $label = $media->original_name;
        $images->delete($media);
        $this->audit->log('media.deleted', null, $label);

        return redirect()->route('admin.media.index')->with('status', 'Foto eliminata.');
    }
}
