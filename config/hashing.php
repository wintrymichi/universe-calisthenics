<?php

return [

    // Argon2id per le password (serve PHP compilato con il supporto Argon2: lo verifica
    // "php artisan uc:controlla"). Per passare a bcrypt: HASH_DRIVER=bcrypt e, finché tutti
    // non hanno fatto un nuovo accesso, HASH_VERIFY=false; a ogni login la password viene
    // salvata di nuovo con il nuovo algoritmo. Vedi docs/sicurezza.md.
    'driver' => env('HASH_DRIVER', 'argon2id'),

    'bcrypt' => [
        'rounds' => env('BCRYPT_ROUNDS', 12),
        'verify' => env('HASH_VERIFY', true),
        'limit' => env('BCRYPT_LIMIT', null),
    ],

    'argon' => [
        'memory' => env('ARGON_MEMORY', 65536),
        'threads' => env('ARGON_THREADS', 1),
        'time' => env('ARGON_TIME', 4),
        'verify' => env('HASH_VERIFY', true),
    ],

    'rehash_on_login' => true,

];
