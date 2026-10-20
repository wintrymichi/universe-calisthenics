@use('App\Support\Text')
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
            @if (! empty($site['instagram']))
                <a href="{{ $site['instagram'] }}" rel="noopener noreferrer">Instagram</a> ·
            @endif
            @if (! empty($site['facebook']))
                <a href="{{ $site['facebook'] }}" rel="noopener noreferrer">Facebook</a> ·
            @endif
            <a href="{{ url('/privacy') }}">Privacy</a>
        </p>
    </div>
</footer>
