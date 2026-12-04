@use('App\Support\Format')
@use('App\Support\Text')
@php
    $image = $content->media($data['immagine'] ?? null);
    // Le altre foto si alternano con la prima (solo CSS, vedi motion.css); senza la prima non partono.
    $slides = $image === null ? [] : collect((array) ($data['altre_foto'] ?? []))
        ->map(fn ($mediaId) => is_string($mediaId) ? $content->media($mediaId) : null)
        ->filter(fn ($media) => $media !== null && $media->id !== $image->id)
        ->unique('id')->take(47)->values()->all();
    $slidesId = ($id ?: 'apertura').'-pausa';
    $schedule = ($data['mostra_lezioni'] ?? true) ? $content->schedule() : null;
    $weekId = ($id ?: 'apertura').'-settimana';
@endphp
<section class="section wrap" @if ($id) id="{{ $id }}" @endif>
    <div class="opening">
        <div class="opening__photo">
            @if ($slides)
                <input type="checkbox" class="slides__pause-input visually-hidden" id="{{ $slidesId }}">
                <div class="slides slides--n{{ count($slides) + 1 }}">
                    @include('site.partials.image', ['image' => $image, 'width' => 2400, 'minWidth' => 1600, 'sizes' => '(min-width: 1200px) 75vw, 100vw', 'eager' => true, 'class' => 'slides__item'])
                    @foreach ($slides as $slide)
                        @include('site.partials.image', ['image' => $slide, 'width' => 2400, 'minWidth' => 1600, 'sizes' => '(min-width: 1200px) 75vw, 100vw', 'class' => 'slides__item slides__item--extra', 'decorative' => true, 'lowPriority' => true])
                    @endforeach
                </div>
                <label class="slides__pause" for="{{ $slidesId }}">
                    <span class="visually-hidden">Ferma le foto che cambiano</span>
                </label>
            @else
                @include('site.partials.image', ['image' => $image, 'width' => 2400, 'minWidth' => 1600, 'sizes' => '(min-width: 1200px) 75vw, 100vw', 'eager' => true])
            @endif
            <div class="opening__title">
                <{{ $heading }}>{{ Text::inline($data['titolo'] ?? '') }}</{{ $heading }}>
                @if (! empty($data['testo']))
                    <p>{{ Text::format($data['testo']) }}</p>
                @endif
            </div>
        </div>
        @if ($schedule !== null)
            <aside class="week" aria-labelledby="{{ $weekId }}">
                <h2 id="{{ $weekId }}">Lezioni della settimana</h2>
                @if ($schedule['items'])
                    <ol>
                        @foreach ($schedule['items'] as $lesson)
                            <li>
                                <span class="week__day">{{ Format::day($lesson['giorno'] ?? null, true) }}</span>
                                <span>{{ $lesson['inizio'] ?? '' }}</span>
                                <span class="week__course">{{ $lesson['corso'] ?? '' }}</span>
                            </li>
                        @endforeach
                    </ol>
                @else
                    <p class="week__empty">{{ Text::inline('[Orari dei corsi da inserire]') }}</p>
                @endif
                @if ($schedule['da_verificare'])
                    <p><span class="stamp">Orari da verificare</span></p>
                @endif
                @if (! empty($data['invito']))
                    <p>{{ Text::format($data['invito']) }}</p>
                @endif
                <p><a href="{{ url('/orari') }}">Tutti gli orari</a></p>
            </aside>
        @endif
    </div>
</section>
