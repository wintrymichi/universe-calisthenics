@use('App\Support\Format')
@use('App\Support\Text')
@php
    $image = $content->media($data['immagine'] ?? null);
    $schedule = ($data['mostra_lezioni'] ?? true) ? $content->schedule() : null;
    $weekId = ($id ?: 'apertura').'-settimana';
@endphp
<section class="section wrap" @if ($id) id="{{ $id }}" @endif>
    <div class="opening">
        <div class="opening__photo">
            @include('site.partials.image', ['image' => $image, 'width' => 1600, 'sizes' => '(min-width: 1200px) 800px, 100vw', 'eager' => true])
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
