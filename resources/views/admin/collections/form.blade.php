@extends('layouts.admin')

@php
    $title = $item ? 'Modifica: '.(\App\Content\Documents::itemSummary($slug, $item) ?: $config['item']) : $config['new'];
@endphp

@section('title', $title)
@section('crumbs')
    <li><a href="{{ route('admin.collections.index', $slug) }}">{{ $config['label'] }}</a></li>
    <li>{{ $item ? 'Modifica' : $config['new'] }}</li>
@endsection
@section('heading', $title)
@section('lead', 'Le modifiche vanno nella bozza: sul sito compaiono quando pubblichi l\'elenco.')

@section('content')
    <form method="post" action="{{ $item ? route('admin.collections.update', [$slug, $item['id']]) : route('admin.collections.store', $slug) }}" class="form" enctype="multipart/form-data">
        @csrf
        @if ($item)
            @method('put')
        @endif
        @include('admin.fields.fields', [
            'fields' => $fields,
            'values' => $values,
            'name' => 'data',
            'dot' => 'data',
            'upload' => 'upload',
            'uploadDot' => 'upload',
            'hasOld' => session()->hasOldInput('data'),
            'library' => $library,
        ])
        <div class="form-actions form-actions--sticky">
            <button class="btn" type="submit">Salva nella bozza</button>
            <a href="{{ route('admin.collections.index', $slug) }}@if ($item)#{{ $item['id'] }}@endif">Annulla</a>
        </div>
    </form>
@endsection
