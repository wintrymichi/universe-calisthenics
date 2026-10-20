@extends('layouts.admin')
@use('App\Support\Format')

@section('title', 'Versioni precedenti')
@section('crumbs')
    <li><a href="{{ $entry->editUrl() }}">{{ $entry->label() }}</a></li>
    <li>Versioni precedenti</li>
@endsection
@section('heading', 'Versioni precedenti')
@section('lead', 'Ogni pubblicazione salva una versione; si tengono le ultime '.\App\Models\ContentEntry::KEEP_REVISIONS.'. Una versione ripristinata diventa la bozza: la controlli in anteprima e la pubblichi.')

@section('content')
    @include('admin.partials.revisions', [
        'revisions' => $revisions,
        'current' => $entry->published_at,
        'restoreRoute' => fn ($revision) => route('admin.content.restore', [$entry, $revision]),
    ])
@endsection
