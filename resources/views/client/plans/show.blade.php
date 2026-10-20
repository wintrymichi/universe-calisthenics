@extends('layouts.client')

@section('title', $plan->publishedTitle())

@section('content')
    <p><a href="{{ route('client.plans.index') }}">← Le mie schede</a></p>
    @include('client.plans.workout', ['plan' => $plan, 'files' => $files, 'heading' => 'h1', 'label' => $plan->isCurrent() ? 'Scheda in corso' : 'Scheda precedente'])
@endsection
