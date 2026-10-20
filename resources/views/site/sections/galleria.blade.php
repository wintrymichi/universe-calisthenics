@use('App\Support\Text')
@php
    $photos = array_values(array_filter((array) ($data['foto'] ?? []), 'is_array'));
@endphp
<section class="section wrap" @if ($id) id="{{ $id }}" @endif>
    @if (! empty($data['titolo']))
        <div class="section__head">
            <{{ $heading }} class="section__title">{{ Text::inline($data['titolo']) }}</{{ $heading }}>
        </div>
    @endif
    <div class="gallery">
        @foreach ($photos as $photo)
            <figure>
                @include('site.partials.image', ['image' => $content->media($photo['immagine'] ?? null), 'width' => 480, 'sizes' => '(min-width: 900px) 33vw, 100vw'])
                @if (! empty($photo['didascalia']))
                    <figcaption>{{ Text::inline($photo['didascalia']) }}</figcaption>
                @endif
            </figure>
        @endforeach
    </div>
</section>
