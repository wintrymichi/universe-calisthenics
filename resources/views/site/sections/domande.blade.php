@use('App\Support\Text')
@php
    $items = array_values(array_filter((array) ($data['voci'] ?? []), 'is_array'));
@endphp
<section class="section wrap" @if ($id) id="{{ $id }}" @endif>
    <div class="section__head">
        <{{ $heading }} class="section__title">{{ Text::inline(($data['titolo'] ?? '') ?: 'Domande frequenti') }}</{{ $heading }}>
    </div>
    <div class="faq">
        @foreach ($items as $item)
            <details>
                <summary>{{ Text::inline($item['domanda'] ?? '') }}</summary>
                <div>
                    <p>{{ Text::format($item['risposta'] ?? '') }}</p>
                </div>
            </details>
        @endforeach
    </div>
</section>
