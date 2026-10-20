<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') · Anteprima</title>
    @include('partials.icons')
    @vite('resources/css/site.css')
</head>
<body>
    <div class="preview-bar" role="status">
        <div class="wrap">
            <p><strong>Anteprima</strong> @yield('bar')</p>
            <div>@yield('actions')</div>
        </div>
    </div>
    <main id="contenuto" class="wrap client-main">
        @yield('content')
    </main>
</body>
</html>
