@use('App\Support\Text')
@php
    $trainers = array_values(array_filter($content->trainers(), 'is_array'));
@endphp
<section class="section wrap" @if ($id) id="{{ $id }}" @endif>
    <div class="section__head">
        <{{ $heading }} class="section__title">{{ Text::inline(($data['titolo'] ?? '') ?: 'Allenatori') }}</{{ $heading }}>
    </div>
    @if ($trainers === [])
        <p class="empty">{{ Text::inline('[Allenatori da inserire]') }}</p>
    @else
        <div class="trainers">
            @foreach ($trainers as $trainer)
                <article class="trainer">
                    <div class="trainer__photo">
                        @include('site.partials.image', ['image' => $content->media($trainer['foto'] ?? null), 'width' => 480, 'sizes' => '180px', 'placeholder' => '[Foto]'])
                    </div>
                    <div class="trainer__body">
                        <h3>{{ $trainer['nome'] ?? '' }}</h3>
                        @if (! empty($trainer['bio']))
                            <p>{{ Text::format($trainer['bio']) }}</p>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</section>
