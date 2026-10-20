@use('App\Support\Text')
@php
    $instagram = Text::url($site['instagram'] ?? null);
    $facebook = Text::url($site['facebook'] ?? null);
@endphp
<footer class="site-footer">
    <div class="wrap">
        <div>
            <p>
                {{ $site['nome'] ?? config('app.name') }}
                @if (! empty($site['indirizzo']))
                    · {{ $site['indirizzo'] }}, {{ $site['cap_citta'] ?? '' }}
                @endif
            </p>
            <p>
                @if (! empty($site['telefono']))
                    <a href="tel:{{ Text::tel($site['telefono']) }}">{{ $site['telefono'] }}</a>
                @endif
                @if (! empty($site['telefono']) && ! empty($site['email']))
                    ·
                @endif
                @if (! empty($site['email']))
                    <a href="mailto:{{ $site['email'] }}">{{ $site['email'] }}</a>
                @endif
            </p>
        </div>
        <p>
            @if ($instagram)
                <a href="{{ $instagram }}" rel="noopener noreferrer">Instagram</a> ·
            @endif
            @if ($facebook)
                <a href="{{ $facebook }}" rel="noopener noreferrer">Facebook</a> ·
            @endif
            <a href="{{ url('/privacy') }}">Privacy</a>
        </p>
    </div>
</footer>
