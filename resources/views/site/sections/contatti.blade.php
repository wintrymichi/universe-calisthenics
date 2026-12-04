@use('App\Support\Text')
@php
    $settings = $content->settings();
    $image = $content->media($data['immagine'] ?? null);
    $map = Text::url($settings['mappa_url'] ?? null);
@endphp
<section class="section wrap" @if ($id) id="{{ $id }}" @endif>
    <div class="contact">
        <div class="contact__info">
            <{{ $heading }} class="section__title">{{ Text::inline(($data['titolo'] ?? '') ?: 'Dove siamo') }}</{{ $heading }}>
            <p class="contact__address">
                @if (! empty($settings['indirizzo']))
                    {{ $settings['indirizzo'] }}<br>{{ $settings['cap_citta'] ?? '' }}
                @else
                    {{ Text::inline('[Indirizzo da inserire]') }}
                @endif
            </p>
            @if (! empty($settings['telefono']) || ! empty($settings['email']))
                <p>
                    @if (! empty($settings['telefono']))
                        Telefono <a href="tel:{{ Text::tel($settings['telefono']) }}">{{ $settings['telefono'] }}</a>
                    @endif
                    @if (! empty($settings['telefono']) && ! empty($settings['email']))
                        <br>
                    @endif
                    @if (! empty($settings['email']))
                        Email <a href="mailto:{{ $settings['email'] }}">{{ $settings['email'] }}</a>
                    @endif
                </p>
            @endif
            @if (! empty($settings['come_arrivare']))
                <p class="contact__text">{{ Text::format($settings['come_arrivare']) }}</p>
            @endif
            @if ($map)
                <p><a href="{{ $map }}" rel="noopener noreferrer">Apri la mappa</a></p>
            @endif
            @if (! empty($data['testo']))
                <p class="contact__text">{{ Text::format($data['testo']) }}</p>
            @endif
            @if ($data['mostra_apertura'] ?? true)
                @include('site.partials.hours', ['settings' => $settings])
            @endif
        </div>
        @if ($image)
            <div class="contact__media">
                @include('site.partials.image', ['image' => $image, 'width' => 1600, 'minWidth' => 960, 'sizes' => '(min-width: 900px) 60vw, 100vw'])
            </div>
        @endif
    </div>
</section>
