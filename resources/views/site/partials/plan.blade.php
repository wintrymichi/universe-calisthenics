@use('App\Support\Format')
@use('App\Support\Text')
@php
    // Il primo prezzo è quello in evidenza (il prezzo pieno); gli altri (per esempio "Studenti") vengono sotto.
    $variants = array_values(array_filter((array) ($plan['varianti'] ?? []), fn ($variant) => is_array($variant) && ($variant['prezzo'] ?? null) !== null));
    $main = $variants[0] ?? null;
    $others = array_slice($variants, 1);
    $includes = array_values(array_filter((array) ($plan['comprende'] ?? []), 'is_string'));
    $hasInstalments = (bool) array_filter($variants, fn ($variant) => ! empty($variant['rate_numero']) && ! empty($variant['rate_importo']));
    $ribbon = trim((string) ($plan['nastro'] ?? ''));
@endphp
<article @class(['plan', 'plan--featured' => $ribbon !== ''])>
    @if ($ribbon !== '')
        <p class="plan__ribbon">{{ $ribbon }}</p>
    @endif
    <header class="plan__head">
        <{{ $heading }} class="plan__name">{{ $plan['nome'] ?? '' }}</{{ $heading }}>
        @if (! empty($plan['durata']))
            <p class="plan__meta">{{ Text::inline($plan['durata']) }}</p>
        @endif
    </header>

    <div class="plan__pricing">
        <p class="plan__price">
            @if ($main === null)
                {{ Text::inline('[Prezzo da inserire]') }}
            @else
                @if (count($variants) > 1 && ! empty($main['etichetta']))
                    <span class="plan__price-label">{{ $main['etichetta'] }}</span>
                @endif
                {{ Format::chf($main['prezzo']) }}
            @endif
        </p>
        @if ($others)
            <ul class="plan__alt">
                @foreach ($others as $variant)
                    <li>{{ ($variant['etichetta'] ?? '') ?: 'Altro prezzo' }} <strong>{{ Format::chf($variant['prezzo']) }}</strong></li>
                @endforeach
            </ul>
        @endif
    </div>

    @if (! empty($plan['descrizione']))
        <p class="plan__desc">{{ Text::format($plan['descrizione']) }}</p>
    @endif

    @if ($includes)
        <div class="plan__block">
            <p class="plan__label">Comprende</p>
            <ul class="plan__includes">
                @foreach ($includes as $line)
                    <li>{{ Text::inline($line) }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($hasInstalments)
        <div class="plan__block">
            <p class="plan__label">A rate</p>
            <ul class="plan__instalments">
                @foreach ($variants as $variant)
                    @if (! empty($variant['rate_numero']) && ! empty($variant['rate_importo']))
                        <li>
                            @if (count($variants) > 1)
                                {{ ($variant['etichetta'] ?? '') ?: 'Prezzo' }}:
                            @endif
                            {{ $variant['rate_numero'] }} rate da {{ Format::chf($variant['rate_importo']) }}@if (! empty($variant['rate_totale'])) (totale {{ Format::chf($variant['rate_totale']) }})@endif
                        </li>
                    @endif
                @endforeach
            </ul>
        </div>
    @endif

    @if (! empty($plan['condizioni']))
        <details class="plan__conditions">
            <summary>Condizioni</summary>
            <p>{{ Text::format($plan['condizioni']) }}</p>
        </details>
    @endif

    @if ($plan['da_verificare'] ?? false)
        <p class="plan__foot"><span class="stamp">Prezzo e contenuti da verificare</span></p>
    @endif
</article>
