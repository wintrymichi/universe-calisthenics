@use('App\Support\Format')
@use('App\Support\Text')
@php
    $variants = array_values(array_filter((array) ($plan['varianti'] ?? []), fn ($variant) => is_array($variant) && ($variant['prezzo'] ?? null) !== null));
    $prices = array_map(fn ($variant) => (float) $variant['prezzo'], $variants);
    $includes = array_values(array_filter((array) ($plan['comprende'] ?? []), 'is_string'));
    $hasInstalments = (bool) array_filter($variants, fn ($variant) => ! empty($variant['rate_numero']) && ! empty($variant['rate_importo']));
    $showPrices = count($variants) > 1 || $hasInstalments;
@endphp
<article class="plan">
    <div class="plan__head">
        <{{ $heading }} class="plan__name">{{ $plan['nome'] ?? '' }}</{{ $heading }}>
        <p class="plan__price">
            @if ($prices === [])
                {{ Text::inline('[Prezzo da inserire]') }}
            @elseif (count($prices) === 1)
                {{ Format::chf($prices[0]) }}
            @else
                da {{ Format::chf(min($prices)) }}
            @endif
        </p>
    </div>
    @if (! empty($plan['durata']))
        <p class="plan__meta">{{ $plan['durata'] }}</p>
    @endif
    @if (! empty($plan['descrizione']))
        <p class="plan__desc">{{ Text::format($plan['descrizione']) }}</p>
    @endif
    @if ($showPrices || $includes || ! empty($plan['condizioni']))
        <dl class="plan__details">
            @if ($showPrices)
                <dt>Prezzi</dt>
                <dd>
                    <ul>
                        @foreach ($variants as $variant)
                            <li>
                                {{ ($variant['etichetta'] ?? '') ?: 'Prezzo' }}: {{ Format::chf($variant['prezzo']) }}@if (! empty($variant['rate_numero']) && ! empty($variant['rate_importo'])),
                                    oppure {{ $variant['rate_numero'] }} rate da {{ Format::chf($variant['rate_importo']) }}@if (! empty($variant['rate_totale'])) (totale {{ Format::chf($variant['rate_totale']) }})@endif
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </dd>
            @endif
            @if ($includes)
                <dt>Comprende</dt>
                <dd>
                    <ul>
                        @foreach ($includes as $line)
                            <li>{{ Text::inline($line) }}</li>
                        @endforeach
                    </ul>
                </dd>
            @endif
            @if (! empty($plan['condizioni']))
                <dt>Condizioni</dt>
                <dd>{{ Text::format($plan['condizioni']) }}</dd>
            @endif
        </dl>
    @endif
    @if (($markItem ?? true) && ($plan['da_verificare'] ?? false))
        <p class="stamp">Dati da verificare</p>
    @endif
</article>
