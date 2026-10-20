@extends('layouts.admin')

@section('title', 'Versioni · '.$plan->title())
@section('crumbs')
    <li><a href="{{ route('admin.clients.index') }}">Clienti</a></li>
    <li><a href="{{ route('admin.clients.show', $client) }}">{{ $client->fullName() }}</a></li>
    <li><a href="{{ route('admin.plans.edit', [$client, $plan]) }}">{{ $plan->title() }}</a></li>
    <li>Versioni precedenti</li>
@endsection
@section('heading', 'Versioni precedenti')
@section('lead', 'Ogni pubblicazione della scheda salva una versione; si tengono le ultime '.\App\Models\WorkoutPlan::KEEP_REVISIONS.'. Una versione ripristinata diventa la bozza: la controlli e la pubblichi.')

@section('content')
    @include('admin.partials.revisions', [
        'revisions' => $revisions,
        'current' => $plan->published_at,
        'restoreRoute' => fn ($revision) => route('admin.plans.restore', [$client, $plan, $revision]),
    ])
@endsection
