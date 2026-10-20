<?php

namespace App\Support;

use App\Rules\SafeUrl;
use Illuminate\Support\HtmlString;

/**
 * Testo semplice scritto nel pannello, reso in HTML sicuro: prima si fa l'escape di tutto,
 * poi si aggiungono a capo, link a email e numeri di telefono e l'evidenziazione dei
 * segnaposto tra parentesi quadre (es. "[Da completare: orari dei corsi kids]").
 */
final class Text
{
    public static function format(?string $text): HtmlString
    {
        if ($text === null || trim($text) === '') {
            return new HtmlString('');
        }

        return new HtmlString(nl2br(self::links(self::placeholders(e(trim($text)))), false));
    }

    /**
     * Una riga sola: niente link, solo segnaposto evidenziati.
     */
    public static function inline(?string $text): HtmlString
    {
        return new HtmlString(self::placeholders(e((string) $text)));
    }

    /**
     * HTML dell'editor: ripulito di nuovo prima di mostrarlo, con i segnaposto evidenziati
     * solo nel testo e mai dentro i tag.
     */
    public static function rich(?string $html): HtmlString
    {
        if ($html === null || trim($html) === '') {
            return new HtmlString('');
        }

        $parts = preg_split('/(<[^>]*>)/', app(HtmlSanitizer::class)->clean($html), -1, PREG_SPLIT_DELIM_CAPTURE);

        foreach ($parts as $index => $part) {
            if ($index % 2 === 0) {
                $parts[$index] = self::placeholders($part);
            }
        }

        return new HtmlString(implode('', $parts));
    }

    /**
     * Un link scritto nel pannello, solo se è ancora tra quelli ammessi.
     */
    public static function url(mixed $url): ?string
    {
        return is_string($url) && $url !== '' && SafeUrl::isSafe($url) ? trim($url) : null;
    }

    /**
     * Numero svizzero in formato tel: (+41...).
     */
    public static function tel(string $number): string
    {
        $digits = preg_replace('/\(0\)/', '', $number);
        $digits = preg_replace('/[^\d+]/', '', $digits);

        if (str_starts_with($digits, '0041')) {
            $digits = '+41'.substr($digits, 4);
        } elseif (str_starts_with($digits, '0')) {
            $digits = '+41'.substr($digits, 1);
        }

        return $digits;
    }

    private static function placeholders(string $html): string
    {
        return preg_replace('/\[[^\[\]\n]{2,200}\]/u', '<mark class="todo">$0</mark>', $html);
    }

    private static function links(string $html): string
    {
        $html = preg_replace_callback(
            '/(?<![\w.@-])[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(?:\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,}(?![\w@])/',
            fn (array $m) => '<a href="mailto:'.$m[0].'">'.$m[0].'</a>',
            $html,
        );

        return preg_replace_callback(
            '/(?<![\w+\/=-])(?:\+41|0041)?\s?(?:\(0\))?\s?0?\d{2}[ .]?\d{3}[ .]?\d{2}[ .]?\d{2}(?![\w-])/',
            function (array $m) {
                $number = trim($m[0]);
                $tel = self::tel($number);

                return strlen(preg_replace('/\D/', '', $tel)) === 11
                    ? str_replace($number, '<a href="tel:'.$tel.'">'.$number.'</a>', $m[0])
                    : $m[0];
            },
            $html,
        );
    }
}
