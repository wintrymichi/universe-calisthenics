@use('App\Models\Membership')
@use('App\Support\Format')
{{-- Area clienti: l'abbonamento del cliente, con la scadenza e, se è a entrate, le entrate usate. --}}
@php
    $status = $membership->status();
    $days = $membership->daysLeftText();
@endphp
<section class="membership-card membership-card--{{ $status }}" aria-labelledby="abbonamento-titolo">
    <p class="workout__label">Il mio abbonamento</p>
    <h2 class="membership-card__title" id="abbonamento-titolo">{{ $membership->title() }}</h2>

    @if ($status === Membership::STATUS_UPCOMING)
        <p class="membership-card__big">Inizia il {{ Format::date($membership->starts_on) }}</p>
    @elseif ($status === Membership::STATUS_EXPIRED)
        <p class="membership-card__big">Scaduto il {{ Format::date($membership->ends_on) }}</p>
        <p>Per rinnovarlo parla con la palestra.</p>
    @elseif ($status === Membership::STATUS_USED_UP)
        <p class="membership-card__big">{{ $membership->entries_total === 1 ? 'Hai usato la tua entrata' : 'Hai usato tutte le '.$membership->entries_total.' entrate' }}</p>
        <p>Per continuare parla con la palestra.</p>
    @elseif ($membership->isEntries())
        <p class="membership-card__big">
            {{ $membership->entriesLeft() === 1 ? 'Ti resta 1 entrata' : 'Ti restano '.$membership->entriesLeft().' entrate' }}
            <span>su {{ $membership->entries_total }}</span>
        </p>
        @if ($membership->ends_on)
            <p>Da usare entro il <strong>{{ Format::date($membership->ends_on) }}</strong>.</p>
        @endif
    @else
        <p class="membership-card__big">Valido fino al {{ Format::date($membership->ends_on) }}</p>
    @endif

    <p class="workout__meta">
        <span>{{ $membership->kindLabel() }}</span>
        <span>{{ ucfirst(Format::period($membership->starts_on->format('Y-m-d'), $membership->ends_on?->format('Y-m-d'))) }}</span>
        @if ($days !== '' && $status !== Membership::STATUS_EXPIRED)
            <span>{{ ucfirst($days) }}</span>
        @endif
    </p>

    @if ($next)
        <p class="membership-card__next">Il prossimo abbonamento, {{ $next->title() }}, inizia il {{ Format::date($next->starts_on) }}.</p>
    @endif

    @if ($membership->isEntries() && $membership->entries->isNotEmpty())
        <details class="membership-card__entries">
            <summary>Le mie entrate ({{ $membership->entries->count() }})</summary>
            <ol reversed>
                @foreach ($membership->entries as $entry)
                    <li class="mono">{{ Format::date($entry->used_on) }}</li>
                @endforeach
            </ol>
        </details>
    @endif
</section>
