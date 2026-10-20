@use('App\Support\Format')
{{-- Elenco delle versioni pubblicate di un contenuto o di una scheda. --}}
@if ($revisions->isEmpty())
    <p class="panel">Non ci sono ancora versioni: la prima nasce alla prima pubblicazione.</p>
@else
    <ul class="rows">
        @foreach ($revisions as $revision)
            <li>
                <div class="rows__main">
                    <div class="rows__title">Pubblicata il {{ Format::dateTime($revision->published_at) }}</div>
                    <div class="rows__sub">
                        da {{ $revision->publisher?->fullName() ?? 'un account non più presente' }}
                        @if ($current && $revision->published_at?->equalTo($current))
                            <span class="badge badge--live">Versione attuale</span>
                        @endif
                    </div>
                </div>
                <div class="rows__actions">
                    <form method="post" action="{{ $restoreRoute($revision) }}" data-confirm="Ripristinare questa versione come bozza? Le modifiche non pubblicate di adesso andranno perse.">
                        @csrf
                        <button class="btn btn--ghost btn--small" type="submit">Ripristina come bozza</button>
                    </form>
                </div>
            </li>
        @endforeach
    </ul>
    {{ $revisions->links() }}
@endif
