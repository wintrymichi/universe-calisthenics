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
    <div class="client-bar">
        <div class="wrap">
            <span>{{ auth()->user()->fullName() }}</span>
            <nav aria-label="Area clienti">
                <a href="{{ route('client.plans.index') }}">Le mie schede</a>
                <a href="{{ route('password.change') }}">Password</a>
                <a href="{{ route('client.export') }}">Scarica i miei dati</a>
                <form method="post" action="{{ route('logout') }}" class="inline-form">
                    @csrf
                    <button class="btn--link" type="submit">Esci</button>
                </form>
            </nav>
        </div>
    </div>
    <main id="contenuto" class="wrap client-main">
        @include('partials.flash')
        @yield('content')
    </main>
    @include('partials.site-footer')
</body>
</html>
