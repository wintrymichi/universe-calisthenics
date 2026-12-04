{{-- Pagine di errore: nessun accesso al database, così funzionano anche quando il database non risponde. --}}
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') · {{ config('app.name') }}</title>
    @include('partials.icons')
    @vite('resources/css/site.css')
</head>
<body>
    <header class="site-header">
        <div class="wrap site-header__inner">
            <a class="brand" href="{{ url('/') }}">
                <img src="{{ asset('images/logo.png') }}" alt="" width="44" height="44">
                <span>{{ config('app.name') }}</span>
            </a>
        </div>
    </header>
    <main id="contenuto" class="wrap error-page">
        <div class="narrow">
            @hasSection('code')
                <p class="error-page__code">Errore @yield('code')</p>
            @endif
            <h1 class="page-title">@yield('title')</h1>
            <p class="page-lead">@yield('message')</p>
            @hasSection('code')
                <p class="form-actions">
                    <a class="btn" href="{{ url('/') }}">Vai alla home</a>
                </p>
            @endif
        </div>
    </main>
</body>
</html>
