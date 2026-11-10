@use('App\Support\Format')
{{-- Pagina del cliente: l'abbonamento attuale con le sue entrate e lo storico degli altri. --}}
<section class="panel" id="abbonamento">
    <h2 class="panel__title">
        Abbonamento
        <a class="btn btn--small" href="{{ route('admin.memberships.create', $client) }}">{{ $current ? 'Nuovo abbonamento' : 'Assegna un abbonamento' }}</a>
    </h2>
    @if (! $current)
        <p>Nessun abbonamento. Assegnane uno: {{ $client->first_name }} vedrà nella sua area fino a quando vale.</p>
    @else
        @include('admin.memberships.card', ['membership' => $current, 'open' => true])

        @php
            $others = $memberships->reject(fn ($membership) => $membership->is($current));
        @endphp
        @if ($others->isNotEmpty())
            <h3 class="membership-history__title">Altri abbonamenti</h3>
            @foreach ($others as $membership)
                @include('admin.memberships.card', ['membership' => $membership, 'open' => false])
            @endforeach
        @endif
    @endif
</section>
