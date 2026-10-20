<?php

return [

    /*
    | Se il sito è dietro un proxy o una CDN (per esempio Cloudflare), indica qui gli IP del proxy,
    | separati da virgola, così Laravel riconosce HTTPS e l'IP reale dei visitatori. Lascia vuoto
    | se il server riceve le richieste direttamente: fidarsi di tutti ("*") permetterebbe di
    | falsificare l'IP e aggirare i limiti ai tentativi di accesso.
    */

    'proxies' => env('TRUSTED_PROXIES') ?: null,

];
