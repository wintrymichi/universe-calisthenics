@php
    $user = auth()->user();
    $unreadMessages = \App\Models\ContactMessage::unread()->count();
    $nav = [
        'Sito' => [
            ['Panoramica', route('admin.dashboard'), 'admin.dashboard'],
            ['Pagine', route('admin.pages.index'), 'admin.pages.*|admin.sections.*'],
            ['Abbonamenti e prezzi', route('admin.collections.index', 'abbonamenti'), 'admin.collections.*:abbonamenti'],
            ['Orari dei corsi', route('admin.collections.index', 'orari'), 'admin.collections.*:orari'],
            ['Allenatori', route('admin.collections.index', 'allenatori'), 'admin.collections.*:allenatori'],
            ['Immagini', route('admin.media.index'), 'admin.media.*'],
            ['Contatti e impostazioni', route('admin.settings.edit'), 'admin.settings.*'],
        ],
        'Persone' => [
            [$unreadMessages ? 'Messaggi ('.$unreadMessages.' da leggere)' : 'Messaggi', route('admin.messages.index'), 'admin.messages.*'],
            ['Clienti e schede', route('admin.clients.index'), 'admin.clients.*|admin.plans.*|admin.memberships.*'],
            ['Entrate', route('admin.entries.index'), 'admin.entries.*'],
            ['Amministratori', route('admin.admins.index'), 'admin.admins.*'],
            ['Registro attività', route('admin.audit.index'), 'admin.audit.*'],
        ],
    ];
    $isCurrent = function (string $pattern) {
        [$routes, $param] = array_pad(explode(':', $pattern, 2), 2, null);

        return request()->routeIs(...explode('|', $routes))
            && ($param === null || request()->route('collection') === $param);
    };
    $currentLabel = collect($nav)->flatten(1)->first(fn ($item) => $isCurrent($item[2]))[0] ?? null;
@endphp
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') · Gestione</title>
    @include('partials.icons')
    @vite(['resources/css/admin.css', 'resources/js/admin.js'])
</head>
<body data-keep-alive="{{ route('admin.session.keep-alive') }}" data-idle-minutes="{{ (int) config('session.admin_idle_minutes', 30) }}">
    <a class="skip-link" href="#contenuto">Vai al contenuto</a>
    <header class="admin-top">
        <div class="admin-top__inner">
            <a class="admin-brand" href="{{ route('admin.dashboard') }}">
                <img src="{{ asset('images/logo.png') }}" alt="" width="36" height="36">
                <span>Gestione</span>
            </a>
            <div class="admin-user">
                <a href="{{ url('/') }}">Vedi il sito</a>
                <a href="{{ route('two-factor.setup') }}">{{ $user->first_name }}: il mio account</a>
                <form method="post" action="{{ route('logout') }}" class="inline-form">
                    @csrf
                    <button class="btn--link" type="submit">Esci</button>
                </form>
            </div>
        </div>
    </header>
    <div class="admin-layout">
        {{-- Sul telefono il menu è chiuso in una tendina che dice dove sei; dal computer è la colonna a sinistra. --}}
        <details class="admin-menu">
            <summary>
                <span class="admin-menu__label">Menu</span>
                <span class="admin-menu__current">{{ $currentLabel ?? 'Scegli una sezione' }}</span>
            </summary>
            @include('admin.partials.nav-list', ['label' => 'Pannello'])
        </details>
        <nav class="admin-nav" aria-label="Pannello">
            @include('admin.partials.nav-list')
        </nav>
        <main id="contenuto" class="admin-main">
            @hasSection('crumbs')
                <ol class="crumbs">@yield('crumbs')</ol>
            @endif
            <h1 class="admin-title">@yield('heading')</h1>
            @hasSection('lead')
                <p class="admin-lead">@yield('lead')</p>
            @endif
            @include('partials.flash')
            @yield('content')
            <p class="notice notice--error session-warning" id="avviso-sessione" role="alert" hidden></p>
        </main>
    </div>
</body>
</html>
