<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Services\Audit\AuditLogger;
use App\Services\Media\ImageProcessor;
use App\Services\Media\MediaUsage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function store(Request $request, ImageProcessor $images): RedirectResponse
    {
        $request->validate([
            'files' => ['required', 'array', 'max:10'],
            'files.*' => ImageProcessor::rules(true),
            'alt' => ['nullable', 'string', 'max:250'],
        ], [], ['files' => 'foto', 'files.*' => 'foto', 'alt' => 'descrizione']);

        $files = $request->file('files');

        foreach ($files as $file) {
            $images->store($file, $request->user(), (string) $request->input('alt', ''));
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
