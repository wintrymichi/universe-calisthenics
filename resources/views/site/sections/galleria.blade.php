@use('App\Support\Text')
@php
    // Prima le foto spuntate dalla libreria, poi quelle con didascalia; senza foto la sezione non compare.
    $photos = collect((array) ($data['scelte'] ?? []))
        ->map(fn ($mediaId) => is_string($mediaId) ? ['image' => $content->media($mediaId), 'caption' => null] : null)
        ->concat(collect((array) ($data['foto'] ?? []))->filter(fn ($row) => is_array($row))->map(fn (array $row) => [
            'image' => $content->media($row['immagine'] ?? null),
            'caption' => is_string($row['didascalia'] ?? null) && trim($row['didascalia']) !== '' ? $row['didascalia'] : null,
        ]))
        ->filter(fn ($photo) => $photo !== null && $photo['image'] !== null)
        ->values();
    $base = $id ?: 'galleria';
    $count = $photos->count();
    // Chiudere la foto grande porta a un indirizzo senza elemento: la pagina resta dov'è.
    $closeHref = '#'.$base.'-chiusa';
@endphp
@if ($count > 0)
    <section class="section wrap" @if ($id) id="{{ $id }}" @endif>
        @if (! empty($data['titolo']))
            <div class="section__head">
                <{{ $heading }} class="section__title">{{ Text::inline($data['titolo']) }}</{{ $heading }}>
            </div>
        @endif
        @if (! empty($data['testo']))
            <p class="section__intro">{{ Text::format($data['testo']) }}</p>
        @endif
        <ul @class(['gallery', 'gallery--mosaic' => $count >= 5]) role="list">
            @foreach ($photos as $photo)
                <li>
                    <figure>
                        <a class="gallery__open" href="#{{ $base }}-foto-{{ $loop->iteration }}">
                            @include('site.partials.image', ['image' => $photo['image'], 'width' => $loop->first && $count >= 5 ? 1600 : 960, 'minWidth' => $loop->first && $count >= 5 ? 1600 : 960, 'sizes' => $loop->first && $count >= 5 ? '(min-width: 900px) 50vw, 100vw' : '(min-width: 900px) 33vw, 50vw'])
                            <span class="visually-hidden">Apri la foto {{ $loop->iteration }} di {{ $count }} in grande</span>
                        </a>
                        @if ($photo['caption'])
                            <figcaption>{{ Text::inline($photo['caption']) }}</figcaption>
                        @endif
                    </figure>
                </li>
            @endforeach
        </ul>

        {{-- Foto in grande: si aprono con il link della foto (#…-foto-N), senza JavaScript. --}}
        @foreach ($photos as $photo)
            @php
                $n = $loop->iteration;
                $prev = $n === 1 ? $count : $n - 1;
                $next = $n === $count ? 1 : $n + 1;
            @endphp
            <div class="lightbox" id="{{ $base }}-foto-{{ $n }}" role="dialog" aria-label="Foto {{ $n }} di {{ $count }}" tabindex="-1">
                <a class="lightbox__backdrop" href="{{ $closeHref }}" tabindex="-1" aria-hidden="true"></a>
                <figure class="lightbox__figure">
                    @include('site.partials.image', ['image' => $photo['image'], 'width' => 3200, 'minWidth' => 2400, 'sizes' => '100vw'])
                    <figcaption>
                        <span class="lightbox__count">{{ $n }} / {{ $count }}</span>
                        @if ($photo['caption'])
                            <span>{{ Text::inline($photo['caption']) }}</span>
                        @endif
                    </figcaption>
                </figure>
                @if ($count > 1)
                    <a class="lightbox__nav lightbox__nav--prev" href="#{{ $base }}-foto-{{ $prev }}"><span class="visually-hidden">Foto precedente</span></a>
                    <a class="lightbox__nav lightbox__nav--next" href="#{{ $base }}-foto-{{ $next }}"><span class="visually-hidden">Foto successiva</span></a>
                @endif
                <a class="lightbox__close" href="{{ $closeHref }}"><span class="visually-hidden">Chiudi la foto</span></a>
            </div>
        @endforeach
    </section>
@endif
