<?php

namespace App\Content;

/**
 * Un campo modificabile dal pannello. Dalla stessa definizione nascono il modulo,
 * le regole di validazione lato server e la pulizia dei dati salvati.
 */
final class Field
{
    /**
     * @param  array<string, string>  $options  per i campi a scelta: valore => etichetta
     * @param  array<int, Field>  $fields  per le righe ripetibili: i campi di ogni riga
     */
    private function __construct(
        public readonly string $name,
        public readonly string $type,
        public readonly string $label,
        public readonly bool $required = false,
        public readonly int $max = 0,
        public readonly array $options = [],
        public readonly array $fields = [],
        public readonly int $maxItems = 20,
        public readonly int $blankRows = 2,
        public readonly string $help = '',
        public readonly string $width = 'full',
        public readonly mixed $default = null,
    ) {}

    public static function text(string $name, string $label, bool $required = false, int $max = 160, string $help = '', string $width = 'full'): self
    {
        return new self($name, 'text', $label, $required, $max, help: $help, width: $width);
    }

    public static function textarea(string $name, string $label, bool $required = false, int $max = 2000, string $help = ''): self
    {
        return new self($name, 'textarea', $label, $required, $max, help: $help);
    }

    public static function richtext(string $name, string $label, bool $required = false, string $help = ''): self
    {
        return new self($name, 'richtext', $label, $required, 20000, help: $help);
    }

    public static function image(string $name, string $label, string $help = ''): self
    {
        return new self($name, 'image', $label, help: $help);
    }

    /**
     * Più foto della libreria in un solo campo: si spuntano quelle già caricate o se ne caricano
     * diverse insieme. Nel dato resta l'elenco dei loro ID, nell'ordine scelto.
     */
    public static function images(string $name, string $label, int $maxItems = 24, string $help = ''): self
    {
        return new self($name, 'images', $label, maxItems: $maxItems, help: $help, default: []);
    }

    public static function select(string $name, string $label, array $options, bool $required = true, string $help = '', string $width = 'full'): self
    {
        return new self($name, 'select', $label, $required, options: $options, help: $help, width: $width, default: $required ? (string) array_key_first($options) : null);
    }

    public static function checkbox(string $name, string $label, string $help = '', bool $default = false): self
    {
        return new self($name, 'checkbox', $label, help: $help, default: $default);
    }

    public static function lines(string $name, string $label, int $maxItems = 15, string $help = 'Una voce per riga.'): self
    {
        return new self($name, 'lines', $label, max: 200, maxItems: $maxItems, help: $help, default: []);
    }

    public static function email(string $name, string $label, bool $required = false, string $help = '', string $width = 'full'): self
    {
        return new self($name, 'email', $label, $required, 254, help: $help, width: $width);
    }

    public static function url(string $name, string $label, bool $required = false, string $help = ''): self
    {
        return new self($name, 'url', $label, $required, 500, help: $help);
    }

    public static function time(string $name, string $label, bool $required = false, string $width = 'third'): self
    {
        return new self($name, 'time', $label, $required, width: $width);
    }

    public static function date(string $name, string $label, bool $required = false, string $width = 'half'): self
    {
        return new self($name, 'date', $label, $required, width: $width);
    }

    public static function number(string $name, string $label, bool $required = false, int $max = 1000, string $width = 'third'): self
    {
        return new self($name, 'number', $label, $required, $max, width: $width);
    }

    public static function money(string $name, string $label, bool $required = false, string $width = 'third'): self
    {
        return new self($name, 'money', $label, $required, 100000, width: $width);
    }

    /**
     * @param  array<int, Field>  $fields
     */
    public static function repeater(string $name, string $label, array $fields, int $maxItems = 20, int $blankRows = 2, string $help = ''): self
    {
        return new self($name, 'repeater', $label, fields: $fields, maxItems: $maxItems, blankRows: $blankRows, help: $help, default: []);
    }
}
