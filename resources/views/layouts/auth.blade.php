<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') · {{ $site['nome'] ?? config('app.name') }}</title>
    @include('partials.icons')
    @vite('resources/css/site.css')
</head>
<body>
    <a class="skip-link" href="#contenuto">Vai al contenuto</a>
    <header class="site-header">
        <div class="wrap site-header__inner">
            <a class="brand" href="{{ url('/') }}">
                <img src="{{ asset('images/logo.png') }}" alt="" width="44" height="44">
                <span>{{ $site['nome'] ?? config('app.name') }}</span>
            </a>
        </div>
    </header>
    <main id="contenuto" class="wrap auth">
        <div class="narrow">
            @yield('content')
        </div>
    </main>
    @include('partials.site-footer')
</body>
</html>
