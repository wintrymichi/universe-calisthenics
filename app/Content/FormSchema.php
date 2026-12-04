<?php

namespace App\Content;

use App\Rules\SafeUrl;
use App\Services\Media\ImageProcessor;
use App\Support\HtmlSanitizer;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Dai campi definiti in Blueprints: valori iniziali, pulizia, validazione lato server e salvataggio
 * dei moduli del pannello. Nei moduli i valori stanno in "data[...]", le foto nuove in "upload[...]".
 */
class FormSchema
{
    /**
     * Foto caricabili insieme in un campo con più foto: 4 × 15 MB resta sotto il post_max_size
     * di 64 MB; oltre, PHP scarterebbe tutto il modulo (pagina 413).
     */
    public const MAX_UPLOADS_AT_ONCE = 4;

    public function __construct(
        private HtmlSanitizer $sanitizer,
        private ImageProcessor $images,
    ) {}

    /**
     * @param  array<int, Field>  $fields
     * @param  array<string, mixed>  $extraRules  regole aggiuntive, con chiavi "data.campo"
     * @return array<string, mixed>
     */
    public function validate(Request $request, array $fields, array $extraRules = []): array
    {
        $input = $request->input('data');
        $uploads = $request->file('upload');
        $input = is_array($input) ? $input : [];
        $uploads = is_array($uploads) ? $uploads : [];

        $clean = $this->clean($fields, $input, $uploads);

        Validator::make(
            ['data' => $clean, 'upload' => $uploads],
            [...$this->rules($fields, 'data'), ...$this->uploadRules($fields, 'upload'), ...$extraRules],
            [],
            [...$this->attributes($fields, 'data'), ...$this->attributes($fields, 'upload')],
        )->after(fn ($validator) => $this->checkImageTotals($validator, $fields, $clean, $uploads))->validate();

        $data = $this->storeUploads($fields, $clean, $uploads, $request);

        return $this->cast($fields, $data);
    }

    /**
     * @param  array<int, Field>  $fields
     * @return array<string, mixed>
     */
    public function defaults(array $fields): array
    {
        $values = [];

        foreach ($fields as $field) {
            $values[$field->name] = $field->default;
        }

        return $values;
    }

    /**
     * Toglie spazi, righe vuote dei ripetitori e righe da eliminare; pulisce l'HTML dell'editor.
     * Le chiavi delle righe restano quelle del modulo, così gli errori tornano al campo giusto.
     *
     * @param  array<int, Field>  $fields
     */
    public function clean(array $fields, array $input, array $uploads = []): array
    {
        $out = [];

        foreach ($fields as $field) {
            $value = $input[$field->name] ?? null;

            $out[$field->name] = match ($field->type) {
                'checkbox' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
                'repeater' => $this->cleanRows($field, $value, $uploads[$field->name] ?? []),
                'lines' => $this->cleanLines($value),
                'money' => $this->cleanMoney($value),
                'richtext' => is_string($value) ? ($this->sanitizer->clean($value) ?: null) : $value,
                'image' => is_string($value) && trim($value) !== '' ? trim($value) : null,
                'images' => $this->cleanImages($value),
                default => is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value,
            };
        }

        return $out;
    }

    /**
     * @param  array<int, Field>  $fields
     * @return array<string, mixed>
     */
    public function rules(array $fields, string $prefix): array
    {
        $rules = [];

        foreach ($fields as $field) {
            $key = $prefix.'.'.$field->name;
            $presence = $field->required ? 'required' : 'nullable';

            switch ($field->type) {
                case 'text':
                case 'textarea':
                case 'richtext':
                    $rules[$key] = [$presence, 'string', 'max:'.$field->max];
                    break;
                case 'url':
                    $rules[$key] = [$presence, 'string', 'max:'.$field->max, new SafeUrl];
                    break;
                case 'email':
                    $rules[$key] = [$presence, 'string', 'max:'.$field->max, 'email:filter'];
                    break;
                case 'select':
                    $rules[$key] = [$presence, Rule::in(array_map('strval', array_keys($field->options)))];
                    break;
                case 'checkbox':
                    $rules[$key] = ['boolean'];
                    break;
                case 'image':
                    $rules[$key] = ['nullable', 'string', 'size:26', Rule::exists('media', 'id')];
                    break;
                case 'images':
                    $rules[$key] = ['array', 'max:'.$field->maxItems];
                    $rules[$key.'.*'] = ['string', 'size:26', Rule::exists('media', 'id')];
                    break;
                case 'lines':
                    $rules[$key] = ['array', 'max:'.$field->maxItems];
                    $rules[$key.'.*'] = ['string', 'max:'.$field->max];
                    break;
                case 'time':
                    $rules[$key] = [$presence, 'date_format:H:i'];
                    break;
                case 'date':
                    $rules[$key] = [$presence, 'date_format:Y-m-d'];
                    break;
                case 'number':
                    $rules[$key] = [$presence, 'integer', 'min:0', 'max:'.$field->max];
                    break;
                case 'money':
                    $rules[$key] = [$presence, 'numeric', 'decimal:0,2', 'min:0', 'max:'.$field->max];
                    break;
                case 'repeater':
                    $rules[$key] = ['array', 'max:'.$field->maxItems];
                    $rules += $this->rules($field->fields, $key.'.*');
                    break;
            }
        }

        return $rules;
    }

    /**
     * @param  array<int, Field>  $fields
     * @return array<string, mixed>
     */
    public function uploadRules(array $fields, string $prefix): array
    {
        $rules = [];

        foreach ($fields as $field) {
            $key = $prefix.'.'.$field->name;

            if ($field->type === 'image') {
                $rules[$key] = ImageProcessor::rules();
            } elseif ($field->type === 'images') {
                $rules[$key] = ['nullable', 'array', 'max:'.self::MAX_UPLOADS_AT_ONCE];
                $rules[$key.'.*'] = ImageProcessor::rules();
            } elseif ($field->type === 'repeater') {
                $rules += $this->uploadRules($field->fields, $key.'.*');
            }
        }

        return $rules;
    }

    /**
     * Nomi leggibili nei messaggi di errore ("Il campo Prezzo (CHF) è obbligatorio").
     *
     * @param  array<int, Field>  $fields
     * @return array<string, string>
     */
    public function attributes(array $fields, string $prefix): array
    {
        $names = [];

        foreach ($fields as $field) {
            $key = $prefix.'.'.$field->name;
            $names[$key] = $field->label;

            if ($field->type === 'repeater') {
                $names += $this->attributes($field->fields, $key.'.*');
            } elseif ($field->type === 'lines' || $field->type === 'images') {
                $names[$key.'.*'] = $field->label;
            }
        }

        return $names;
    }

    /**
     * Valori pronti da salvare: righe riordinate e rinumerate, numeri come numeri.
     *
     * @param  array<int, Field>  $fields
     */
    public function cast(array $fields, array $data): array
    {
        $out = [];

        foreach ($fields as $field) {
            $value = $data[$field->name] ?? null;

            $out[$field->name] = match ($field->type) {
                'repeater' => array_map(fn (array $row) => $this->cast($field->fields, $row), $this->sortRows($value ?? [])),
                'number' => $value === null ? null : (int) $value,
                'money' => $value === null ? null : self::money($value),
                'checkbox' => (bool) $value,
                'lines', 'images' => array_values($value ?? []),
                default => $value,
            };
        }

        return $out;
    }

    public static function money(mixed $value): int|float
    {
        $number = round((float) $value, 2);

        return floor($number) === $number ? (int) $number : $number;
    }

    private function cleanRows(Field $field, mixed $value, mixed $uploads): array
    {
        if (! is_array($value)) {
            return [];
        }

        $uploads = is_array($uploads) ? $uploads : [];
        $rows = [];

        foreach ($value as $key => $row) {
            if (! is_array($row) || filter_var($row['_remove'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                continue;
            }

            $rowUploads = is_array($uploads[$key] ?? null) ? $uploads[$key] : [];
            $clean = $this->clean($field->fields, $row, $rowUploads);

            if ($this->isBlank($field->fields, $clean) && ! $this->hasUpload($rowUploads)) {
                continue;
            }

            $clean['_order'] = is_numeric($row['_order'] ?? null) ? (float) $row['_order'] : null;
            $rows[$key] = $clean;
        }

        return $rows;
    }

    /**
     * Una riga è vuota se non contiene testo, numeri, date o foto: i menu a scelta
     * e le caselle hanno sempre un valore e non contano.
     *
     * @param  array<int, Field>  $fields
     */
    private function isBlank(array $fields, array $row): bool
    {
        foreach ($fields as $field) {
            if (in_array($field->type, ['select', 'checkbox'], true)) {
                continue;
            }

            $value = $row[$field->name] ?? null;

            if ($value !== null && $value !== '' && $value !== []) {
                return false;
            }
        }

        return true;
    }

    private function hasUpload(array $uploads): bool
    {
        foreach ($uploads as $upload) {
            if ($upload instanceof UploadedFile || (is_array($upload) && $this->hasUpload($upload))) {
                return true;
            }
        }

        return false;
    }

    private function sortRows(array $rows): array
    {
        $position = 0;
        $indexed = [];

        foreach ($rows as $row) {
            $indexed[] = [$row['_order'] ?? null, $position++, $row];
        }

        // Le righe con una posizione scritta a mano vanno lì; le altre restano nell'ordine del modulo.
        usort($indexed, fn ($a, $b) => [$a[0] ?? $a[1] + 1, $a[1]] <=> [$b[0] ?? $b[1] + 1, $b[1]]);

        return array_map(function (array $item) {
            unset($item[2]['_order']);

            return $item[2];
        }, $indexed);
    }

    /**
     * Elenco di ID di foto: senza vuoti e senza doppioni, nell'ordine del modulo.
     */
    private function cleanImages(mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return [];
        }

        if (! is_array($value)) {
            return $value;
        }

        $ids = [];
        foreach ($value as $id) {
            // La casella nascosta del modulo arriva vuota (null dopo ConvertEmptyStringsToNull).
            if ($id === null) {
                continue;
            }
            if (! is_string($id)) {
                return $value;
            }
            $id = trim($id);
            if ($id !== '' && ! in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * I campi con più foto (solo al primo livello, non dentro le righe ripetibili) non devono
     * superare il massimo contando anche le foto caricate insieme al salvataggio.
     *
     * @param  array<int, Field>  $fields
     */
    private function checkImageTotals(\Illuminate\Validation\Validator $validator, array $fields, array $clean, array $uploads): void
    {
        foreach ($fields as $field) {
            if ($field->type !== 'images') {
                continue;
            }

            $chosen = is_array($clean[$field->name] ?? null) ? count($clean[$field->name]) : 0;
            $added = is_array($uploads[$field->name] ?? null)
                ? count(array_filter($uploads[$field->name], fn ($file) => $file instanceof UploadedFile))
                : 0;

            if ($chosen + $added > $field->maxItems) {
                $validator->errors()->add(
                    'data.'.$field->name,
                    'In «'.$field->label.'» ci stanno al massimo '.$field->maxItems.' foto: togline qualcuna o caricane meno.',
                );
            }
        }
    }

    private function cleanLines(mixed $value): mixed
    {
        if (is_array($value)) {
            $value = implode("\n", array_filter($value, 'is_string'));
        }

        if (! is_string($value)) {
            return $value === null ? [] : $value;
        }

        return array_values(array_filter(
            array_map('trim', preg_split('/\R/u', $value) ?: []),
            fn (string $line) => $line !== '',
        ));
    }

    private function cleanMoney(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $value = trim(str_replace(["'", '’', ' ', "\u{00A0}"], '', $value));
        $value = preg_replace('/^(CHF|Fr\.?)/i', '', $value);
        $value = preg_replace('/\.[-–]$/u', '', $value);
        $value = str_replace(',', '.', $value);

        return $value === '' ? null : $value;
    }

    /**
     * Le foto nuove caricate nel modulo diventano immagini della libreria; nel dato resta il loro ID.
     */
    private function storeUploads(array $fields, array $data, array $uploads, Request $request): array
    {
        foreach ($fields as $field) {
            $upload = $uploads[$field->name] ?? null;

            if ($field->type === 'image' && $upload instanceof UploadedFile) {
                $data[$field->name] = $this->images->store($upload, $request->user())->getKey();
            } elseif ($field->type === 'images' && is_array($upload)) {
                foreach ($upload as $file) {
                    if ($file instanceof UploadedFile) {
                        $data[$field->name][] = $this->images->store($file, $request->user())->getKey();
                    }
                }
            } elseif ($field->type === 'repeater' && is_array($upload)) {
                foreach ($data[$field->name] ?? [] as $key => $row) {
                    if (is_array($upload[$key] ?? null)) {
                        $data[$field->name][$key] = $this->storeUploads($field->fields, $row, $upload[$key], $request);
                    }
                }
            }
        }

        return $data;
    }
}
