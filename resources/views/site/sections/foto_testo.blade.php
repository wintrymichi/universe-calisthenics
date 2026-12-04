@use('App\Support\Text')
<section class="section wrap" @if ($id) id="{{ $id }}" @endif>
    <div class="photo-text @if (($data['lato'] ?? 'sinistra') === 'destra') photo-text--destra @endif">
        <div class="photo-text__media">
            @include('site.partials.image', ['image' => $content->media($data['immagine'] ?? null), 'width' => 1600, 'minWidth' => 960, 'sizes' => '(min-width: 900px) 50vw, 100vw'])
        </div>
        <div class="photo-text__body">
            @if (! empty($data['titolo']))
                <{{ $heading }} class="section__title">{{ Text::inline($data['titolo']) }}</{{ $heading }}>
            @endif
            <div class="prose">{{ Text::rich($data['testo'] ?? null) }}</div>
        </div>
    </div>
</section>
