@use('App\Support\Format')
{{-- Stato di pubblicazione di un contenuto o di una scheda ($item usa HasDrafts) --}}
<div class="state">
    @if ($item->isPublished())
        <p>
            <span class="badge badge--live">{{ $publishedLabel ?? 'Pubblicato' }}</span>
            il {{ Format::dateTime($item->published_at) }}@if ($item->publisher) da {{ $item->publisher->first_name }}@endif.
        </p>
    @else
        <p><span class="badge badge--off">Non {{ strtolower($publishedLabel ?? 'Pubblicato') }}</span> {{ $notPublished ?? 'Finché non lo pubblichi non si vede sul sito.' }}</p>
    @endif
    @if ($item->hasDraft())
        <p>
            <span class="badge badge--draft">Modifiche in bozza</span>
            salvate il {{ Format::dateTime($item->draft_updated_at) }}@if ($item->draftAuthor) da {{ $item->draftAuthor->first_name }}@endif. Si vedono solo in anteprima finché non le pubblichi.
        </p>
    @endif
</div>
