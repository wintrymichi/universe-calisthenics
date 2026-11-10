{{-- Voci del menu del pannello ($nav, $isCurrent dal layout). Con $label il blocco è un <nav> a sé (il menu del telefono). --}}
@isset($label)<nav aria-label="{{ $label }}">@endisset
<ul class="nav-list">
    @foreach ($nav as $group => $items)
        <li class="nav-list__group" aria-hidden="true">{{ $group }}</li>
        @foreach ($items as [$itemLabel, $href, $pattern])
            <li><a href="{{ $href }}" @if ($isCurrent($pattern)) aria-current="page" @endif>{{ $itemLabel }}</a></li>
        @endforeach
    @endforeach
</ul>
@isset($label)</nav>@endisset
