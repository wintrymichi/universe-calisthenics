@extends('layouts.site')
@use('App\Content\Blueprints')
@inject('content', 'App\Content\ContentRepository')

@php
    $siteName = $content->settings()['nome'] ?? config('app.name');
    $types = Blueprints::sectionTypes();
    $sections = array_values($sections);
    $opensWithTitle = ($sections[0]['type'] ?? null) === 'apertura';
@endphp

@section('title', $slug === 'home' ? $siteName : ($meta['titolo'] ?? '').' · '.$siteName)
@if (! empty($meta['descrizione']))
    @section('description', $meta['descrizione'])
@endif

@section('content')
    @unless ($opensWithTitle)
        <header class="section wrap">
            <h1 class="page-title">{{ $meta['titolo'] ?? '' }}</h1>
        </header>
    @endunless

    @foreach ($sections as $section)
        @if (array_key_exists($section['type'], $types))
            @include('site.sections.'.$section['type'], [
                'data' => (array) ($section['data'] ?? []),
                'id' => $section['id'] ?? null,
                'heading' => $loop->first && $opensWithTitle ? 'h1' : 'h2',
            ])
        @endif
    @endforeach
@endsection
