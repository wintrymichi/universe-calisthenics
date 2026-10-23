@extends('layouts.client')
@use('App\Support\Format')

@section('title', 'La mia area')

@section('content')
    <h1 class="page-title">La mia area</h1>

    @if ($membership)
        @include('client.membership', ['membership' => $membership, 'next' => $nextMembership])
    @endif

    @if ($current)
        @include('client.plans.workout', ['plan' => $current, 'pdf' => $currentPdf, 'label' => 'Scheda in corso'])
    @elseif ($history->isNotEmpty())
        <p class="page-lead">Oggi non hai una scheda in corso. Le schede precedenti sono qui sotto; per una nuova scheda chiedi al tuo allenatore.</p>
    @elseif (! $membership)
        <p class="page-lead">Non hai ancora un abbonamento né una scheda. Quando la palestra li prepara, li trovi qui.</p>
    @endif

    @if ($history->isNotEmpty())
        <section class="history">
            <h2>{{ $current ? 'Altre schede' : 'Schede precedenti' }}</h2>
            <ul>
                @foreach ($history as $plan)
                    <li>
                        <a href="{{ route('client.plans.show', $plan) }}">
                            <span class="history__title">{{ $plan->publishedTitle() }}</span>
                            <span class="mono">{{ Format::period($plan->published['starts_on'] ?? null, $plan->published['ends_on'] ?? null) ?: 'Pubblicata il '.Format::date($plan->published_at) }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
@endsection
