@php
    $siteName = $site['nome'] ?? config('app.name');
    $user = auth()->user();
@endphp
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', $siteName)</title>
    @hasSection('description')
        <meta name="description" content="@yield('description')">
    @endif
    @if ($previewing)
        <meta name="robots" content="noindex, nofollow">
    @endif
    @include('partials.icons')
    @vite('resources/css/site.css')
    @if ($analyticsId)
        {{-- Google tag (gtag.js) o Google Tag Manager (gtm.js): l'avvio è in resources/js/analytics.js, vedi App\Support\Analytics. --}}
        <meta name="uc-analytics" content="{{ $analyticsId }}">
        <script async src="{{ \App\Support\Analytics::scriptUrl($analyticsId) }}"></script>
        @vite('resources/js/analytics.js')
    @endif
</head>
<body>
    <a class="skip-link" href="#contenuto">Vai al contenuto</a>

    @if ($previewing)
        <div class="preview-bar" role="status">
            <div class="wrap">
                <p><strong>Anteprima</strong> Stai vedendo le bozze. I visitatori vedono ancora la versione pubblicata.</p>
                <form method="post" action="{{ route('admin.preview.stop') }}">
                    @csrf
                    <input type="hidden" name="back" value="{{ request()->getRequestUri() }}">
                    <button class="btn" type="submit">Esci dall'anteprima</button>
                    <a class="btn" href="{{ route('admin.dashboard') }}">Torna al pannello</a>
                </form>
            </div>
        </div>
    @endif

    <header class="site-header">
        <div class="wrap site-header__inner">
            <a class="brand" href="{{ url('/') }}">
                <img src="{{ asset('images/logo.png') }}" alt="" width="44" height="44">
                <span>{{ $siteName }}</span>
            </a>
            <nav class="site-nav" aria-label="Principale">
                <ul>
                    @foreach ($menu as $item)
                        <li><a href="{{ $item['url'] }}" @if (request()->is($item['slug'])) aria-current="page" @endif>{{ $item['title'] }}</a></li>
                    @endforeach
                    @if ($user?->isAdmin())
                        <li><a class="site-nav__cta" href="{{ route('admin.dashboard') }}">Gestione</a></li>
                    @elseif ($user?->isClient())
                        <li><a class="site-nav__cta" href="{{ route('client.plans.index') }}">La mia area</a></li>
                    @else
                        <li><a class="site-nav__cta" href="{{ route('login') }}">Area clienti</a></li>
                    @endif
                </ul>
            </nav>
        </div>
    </header>

    <main id="contenuto">
        @yield('content')
    </main>

    @include('partials.site-footer')
</body>
</html>
