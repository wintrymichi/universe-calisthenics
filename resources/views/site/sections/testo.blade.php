@use('App\Support\Text')
<section class="section wrap" @if ($id) id="{{ $id }}" @endif>
    <div class="text-block">
        @if (! empty($data['titolo']))
            <{{ $heading }} class="section__title">{{ Text::inline($data['titolo']) }}</{{ $heading }}>
        @endif
        <div class="prose">{{ Text::rich($data['testo'] ?? null) }}</div>
    </div>
</section>
