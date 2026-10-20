{{-- Azioni di pubblicazione per un contenuto del sito ($entry) --}}
<div class="publish-bar">
    <div class="publish-bar__inner">
        <p class="publish-bar__note">
            @if ($entry->hasDraft())
                Ci sono modifiche non pubblicate.
            @elseif ($entry->isPublished())
                Tutto pubblicato.
            @else
                Non ancora pubblicato.
            @endif
        </p>
        <form method="post" action="{{ route('admin.preview.start') }}" class="inline-form">
            @csrf
            <input type="hidden" name="to" value="{{ $entry->previewPath() }}">
            <button class="btn btn--ghost btn--small" type="submit">Anteprima</button>
        </form>
        @if ($entry->hasDraft())
            <form method="post" action="{{ route('admin.content.publish', $entry) }}" class="inline-form" data-confirm="Pubblicare le modifiche? Saranno subito visibili sul sito.">
                @csrf
                <button class="btn btn--small" type="submit">Pubblica</button>
            </form>
            @if ($entry->isPublished())
                <form method="post" action="{{ route('admin.content.discard', $entry) }}" class="inline-form" data-confirm="Scartare tutte le modifiche non pubblicate? Torna la versione che è ora sul sito.">
                    @csrf
                    <button class="btn btn--danger btn--small" type="submit">Scarta modifiche</button>
                </form>
            @endif
        @endif
        <a class="btn btn--ghost btn--small" href="{{ route('admin.content.revisions', $entry) }}">Versioni precedenti</a>
    </div>
</div>
