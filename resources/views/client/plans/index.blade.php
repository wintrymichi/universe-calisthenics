@extends('layouts.client')
@use('App\Support\Format')

@section('title', 'Le mie schede')

@section('content')
    <h1 class="page-title">Le mie schede</h1>

    @if ($current)
        @include('client.plans.workout', ['plan' => $current, 'files' => $currentFiles, 'label' => 'Scheda in corso'])
    @elseif ($history->isNotEmpty())
        <p class="page-lead">Oggi non hai una scheda in corso. Le schede precedenti sono qui sotto; per una nuova scheda chiedi al tuo allenatore.</p>
    @else
        <p class="page-lead">Non hai ancora una scheda. La prepara il tuo allenatore: quando è pronta la trovi qui.</p>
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
