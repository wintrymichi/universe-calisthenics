@use('App\Support\Text')
@php
    $link = Text::url($data['link_url'] ?? null);
@endphp
<section class="section wrap" @if ($id) id="{{ $id }}" @endif>
    <div class="callout">
        <{{ $heading }}>{{ Text::inline($data['titolo'] ?? '') }}</{{ $heading }}>
        @if (! empty($data['testo']))
            <p>{{ Text::format($data['testo']) }}</p>
        @endif
        @if ($link && ! empty($data['link_testo']))
            <a class="btn" href="{{ $link }}">{{ $data['link_testo'] }}</a>
        @endif
    </div>
</section>
