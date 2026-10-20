<?php

namespace App\Support;

final class TemporaryPassword
{
    public const VALID_DAYS = 7;

    /**
     * Password temporanea casuale, diversa per ogni account: 4 gruppi da 4 caratteri facili da dettare.
     */
    public static function generate(): string
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $max = strlen($alphabet) - 1;

        return collect(range(1, 4))
            ->map(fn () => implode('', array_map(fn () => $alphabet[random_int(0, $max)], range(1, 4))))
            ->implode('-');
    }
}
