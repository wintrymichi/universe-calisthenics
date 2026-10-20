<?php

namespace App\Support;

use App\Content\Blueprints;
use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * Prezzi e date nel formato svizzero: CHF 1'350, 20.10.2026.
 */
final class Format
{
    public static function chf(int|float|string|null $amount): string
    {
        if ($amount === null || $amount === '') {
            return '';
        }

        $amount = (float) $amount;
        $decimals = floor($amount) === $amount ? 0 : 2;

        return 'CHF '.number_format($amount, $decimals, '.', "'");
    }

    public static function date(DateTimeInterface|string|null $date): string
    {
        if ($date === null || $date === '') {
            return '';
        }

        $date = $date instanceof DateTimeInterface ? Carbon::instance($date) : Carbon::parse($date);

        return $date->timezone(config('app.timezone'))->format('d.m.Y');
    }

    public static function dateTime(?DateTimeInterface $date): string
    {
        return $date ? Carbon::instance($date)->timezone(config('app.timezone'))->format('d.m.Y H:i') : '';
    }

    public static function day(string|int|null $day, bool $short = false): string
    {
        $name = Blueprints::DAYS[(string) $day] ?? '';

        return $short ? mb_strtoupper(mb_substr($name, 0, 3)) : $name;
    }

    /**
     * "dal 01.10.2026 al 31.10.2026", "dal 01.10.2026", "fino al 31.10.2026" o niente.
     */
    public static function period(?string $from, ?string $to): string
    {
        return match (true) {
            $from && $to => 'dal '.self::date($from).' al '.self::date($to),
            (bool) $from => 'dal '.self::date($from),
            (bool) $to => 'fino al '.self::date($to),
            default => '',
        };
    }
}
