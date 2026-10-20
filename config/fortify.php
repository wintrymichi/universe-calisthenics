<?php

use Laravel\Fortify\Features;

return [

    'guard' => 'web',

    'passwords' => 'users',

    'username' => 'email',

    'email' => 'email',

    'lowercase_usernames' => true,

    'home' => '/',

    'prefix' => '',

    'domain' => null,

    'middleware' => ['web'],

    'auth_middleware' => 'auth',

    // Limiti ai tentativi definiti in App\Providers\FortifyServiceProvider.
    'limiters' => [
        'login' => 'login',
        'two-factor' => 'two-factor',
    ],

    'paths' => [],

    // Le pagine sono quelle del sito (resources/views/auth); le rotte sono in routes/auth.php.
    'views' => true,

    // Niente registrazione libera, niente modifica del profilo da parte dell'utente.
    'features' => [
        Features::resetPasswords(),
        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]),
    ],

];
