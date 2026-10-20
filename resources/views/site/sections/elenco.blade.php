@use('App\Support\Text')
@php
    $items = array_values(array_filter((array) ($data['voci'] ?? []), 'is_array'));
@endphp
<section class="section wrap" @if ($id) id="{{ $id }}" @endif>
    @if (! empty($data['titolo']))
        <div class="section__head">
            <{{ $heading }} class="section__title">{{ Text::inline($data['titolo']) }}</{{ $heading }}>
        </div>
    @endif
    <ol class="steps">
        @foreach ($items as $item)
            <li class="steps__item">
                <span class="steps__num" aria-hidden="true">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                <h3>{{ Text::inline($item['titolo'] ?? '') }}</h3>
                @if (! empty($item['testo']))
                    <p>{{ Text::format($item['testo']) }}</p>
                @endif
            </li>
        @endforeach
    </ol>
</section>
