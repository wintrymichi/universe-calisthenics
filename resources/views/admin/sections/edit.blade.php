@extends('layouts.admin')

@php
    $pageTitle = $entry->working()['meta']['titolo'] ?? $slug;
@endphp

@section('title', $type['label'].' · '.$pageTitle)
@section('crumbs')
    <li><a href="{{ route('admin.pages.index') }}">Pagine</a></li>
    <li><a href="{{ route('admin.pages.edit', $slug) }}">{{ $pageTitle }}</a></li>
    <li>{{ $type['label'] }}</li>
@endsection
@section('heading', $type['label'])
@section('lead', $type['help'].' Le modifiche vanno nella bozza della pagina.')

@section('content')
    <form method="post" action="{{ route('admin.sections.update', [$slug, $section['id']]) }}" class="form" enctype="multipart/form-data">
        @csrf
        @method('put')
        @include('admin.fields.fields', [
            'fields' => $fields,
            'values' => (array) ($section['data'] ?? []),
            'name' => 'data',
            'dot' => 'data',
            'upload' => 'upload',
            'uploadDot' => 'upload',
            'hasOld' => session()->hasOldInput('data'),
            'library' => $library,
        ])
        <div class="form-actions form-actions--sticky">
            <button class="btn" type="submit">Salva nella bozza</button>
            <a href="{{ route('admin.pages.edit', $slug) }}#{{ $section['id'] }}">Annulla</a>
        </div>
    </form>
@endsection
