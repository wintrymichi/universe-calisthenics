@php
    $current = $hasOld ? old($fieldDot) : $value;
    $id = 'f_'.preg_replace('/[^a-z0-9]+/i', '_', $fieldDot);
    $error = $errors->first($fieldDot) ?: $errors->first($fieldDot.'.*') ?: $errors->first($fieldUploadDot) ?: $errors->first($fieldUploadDot.'.*');
    $describedBy = trim(($field->help !== '' ? $id.'_help ' : '').($error ? $id.'_error' : ''));
    // Dentro le righe di un ripetitore l'obbligo lo controlla solo il server: le righe lasciate
    // vuote (o da togliere) non vengono salvate, e il browser non deve bloccare il salvataggio.
    $browserRequired = $field->required && ! ($inRow ?? false);
    $width = in_array($field->type, ['repeater', 'checkbox', 'image', 'images', 'richtext'], true) ? 'full' : $field->width;
@endphp

@if ($field->type === 'repeater')
    @php
        $rows = is_array($current) ? $current : [];
        if (! $hasOld) {
            $rows = array_values($rows);
            $blanks = max(0, min($field->blankRows, $field->maxItems - count($rows)));
            for ($i = 0; $i < $blanks; $i++) {
                $rows[] = ['__blank' => true];
            }
        }
        $position = 0;
    @endphp
    <fieldset class="repeater">
        <legend>{{ $field->label }}</legend>
        @if ($field->help !== '')
            <p class="repeater__help">{{ $field->help }}</p>
        @endif
        <p class="repeater__help">Le righe lasciate vuote non vengono salvate. Per cambiare l'ordine scrivi la posizione; per togliere una riga spunta «Togli».</p>
        @if ($error)
            <p class="error-text">{{ $error }}</p>
        @endif
        @foreach ($rows as $key => $row)
            @php
                $position++;
                $isBlank = is_array($row) && isset($row['__blank']);
            @endphp
            <fieldset class="repeater-row @if ($isBlank) repeater-row--blank @endif">
                <legend>{{ $isBlank ? 'Riga nuova' : $field->label.' · '.$position }}</legend>
                @include('admin.fields.fields', [
                    'fields' => $field->fields,
                    'values' => $isBlank || ! is_array($row) ? [] : $row,
                    'name' => $fieldName.'['.$key.']',
                    'dot' => $fieldDot.'.'.$key,
                    'upload' => $fieldUpload.'['.$key.']',
                    'uploadDot' => $fieldUploadDot.'.'.$key,
                    'inRow' => true,
                ])
                <div class="row-controls">
                    <label>Posizione
                        <input type="number" name="{{ $fieldName }}[{{ $key }}][_order]" value="{{ $position }}" min="1" max="999">
                    </label>
                    @unless ($isBlank)
                        <label>
                            <input type="checkbox" name="{{ $fieldName }}[{{ $key }}][_remove]" value="1" @checked($hasOld && old($fieldDot.'.'.$key.'._remove'))>
                            Togli
                        </label>
                    @endunless
                </div>
            </fieldset>
        @endforeach
    </fieldset>
@elseif ($field->type === 'checkbox')
    <div class="field field--full">
        <input type="hidden" name="{{ $fieldName }}" value="0">
        <label class="check" for="{{ $id }}">
            <input type="checkbox" id="{{ $id }}" name="{{ $fieldName }}" value="1" @checked(filter_var($current, FILTER_VALIDATE_BOOLEAN)) @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>
            <span>{{ $field->label }}</span>
        </label>
        @include('admin.fields.help')
    </div>
@elseif ($field->type === 'image')
    @php
        $selected = is_string($current) && $current !== '' ? $library->firstWhere('id', $current) : null;
    @endphp
    <div class="field field--full image-field @if ($error) field--error @endif">
        <span class="label" id="{{ $id }}_label">{{ $field->label }}</span>
        <div class="image-field__current">
            @if ($selected)
                <img src="{{ $selected->url(960) }}" alt="" width="120" height="90">
                <span>{{ $selected->original_name }}</span>
            @else
                <div class="photo-placeholder">Nessuna foto</div>
            @endif
        </div>
        <details @if ($error) open @endif>
            <summary>Cambia foto</summary>
            <label for="{{ $id }}_upload">Carica una foto nuova (JPG, PNG o WebP)</label>
            <input type="file" id="{{ $id }}_upload" name="{{ $fieldUpload }}" accept="image/jpeg,image/png,image/webp">
            <p class="help">Oppure scegli una delle foto già caricate:</p>
            <div class="media-picker" role="radiogroup" aria-labelledby="{{ $id }}_label">
                <label>
                    <input type="radio" name="{{ $fieldName }}" value="" @checked(! $selected)>
                    <span class="media-picker__none">Nessuna</span>
                    <span>Nessuna foto</span>
                </label>
                @foreach ($library as $item)
                    <label>
                        <input type="radio" name="{{ $fieldName }}" value="{{ $item->id }}" @checked($selected && $selected->id === $item->id)>
                        <img src="{{ $item->url(960) }}" alt="" width="160" height="120" loading="lazy">
                        <span>{{ $item->original_name }}</span>
                    </label>
                @endforeach
            </div>
        </details>
        @include('admin.fields.help')
    </div>
@elseif ($field->type === 'images')
    @php
        $chosenIds = array_values(array_filter(is_array($current) ? $current : [], 'is_string'));
        $byId = $library->keyBy('id');
        // Prima le foto scelte, nell'ordine in cui compaiono sul sito; poi il resto della libreria.
        $ordered = collect($chosenIds)->map(fn ($mediaId) => $byId->get($mediaId))->filter()
            ->concat($library->reject(fn ($item) => in_array($item->id, $chosenIds, true)));
        $uploadId = $id.'_upload';
    @endphp
    <fieldset class="field field--full images-field @if ($error) field--error @endif" @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>
        <legend class="label">{{ $field->label }}</legend>
        <p class="images-field__count">{{ count($chosenIds) === 1 ? '1 foto scelta' : count($chosenIds).' foto scelte' }} (al massimo {{ $field->maxItems }}).</p>
        <input type="hidden" name="{{ $fieldName }}[]" value="">
        @if ($ordered->isEmpty())
            <p class="help">Nella libreria non ci sono ancora foto: caricale qui sotto o da «Immagini».</p>
        @else
            <div class="media-picker media-picker--multi">
                @foreach ($ordered as $item)
                    <label>
                        <input type="checkbox" name="{{ $fieldName }}[]" value="{{ $item->id }}" @checked(in_array($item->id, $chosenIds, true))>
                        <img src="{{ $item->url(960) }}" alt="" width="160" height="120" loading="lazy">
                        <span>{{ $item->original_name }}</span>
                    </label>
                @endforeach
            </div>
        @endif
        <label for="{{ $uploadId }}">Carica foto nuove (JPG, PNG o WebP, fino a {{ \App\Content\FormSchema::MAX_UPLOADS_AT_ONCE }} insieme; per caricarne tante usa «Immagini» e poi spuntale qui)</label>
        <input type="file" id="{{ $uploadId }}" name="{{ $fieldUpload }}[]" accept="image/jpeg,image/png,image/webp" multiple>
        @include('admin.fields.help')
    </fieldset>
@else
    <div class="field field--{{ $width }} @if ($error) field--error @endif">
        <label for="{{ $id }}" id="{{ $id }}_label">
            {{ $field->label }}@if ($field->required)<span class="req">obbligatorio</span>@endif
        </label>
        @switch($field->type)
            @case('textarea')
                <textarea id="{{ $id }}" name="{{ $fieldName }}" rows="4" maxlength="{{ $field->max }}" @required($browserRequired) @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif @if ($error) aria-invalid="true" @endif>{{ is_scalar($current) ? $current : '' }}</textarea>
                @break
            @case('richtext')
                <textarea id="{{ $id }}" name="{{ $fieldName }}" rows="8" data-richtext data-label-id="{{ $id }}_label" @required($browserRequired) @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>{{ is_scalar($current) ? $current : '' }}</textarea>
                @break
            @case('lines')
                <textarea id="{{ $id }}" name="{{ $fieldName }}" rows="6" @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>{{ is_array($current) ? implode("\n", array_filter($current, 'is_string')) : (is_scalar($current) ? $current : '') }}</textarea>
                @break
            @case('select')
                <select id="{{ $id }}" name="{{ $fieldName }}" @required($browserRequired) @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>
                    @unless ($field->required)
                        <option value="">—</option>
                    @endunless
                    @foreach ($field->options as $optionValue => $optionLabel)
                        <option value="{{ $optionValue }}" @selected(is_scalar($current) && (string) $current === (string) $optionValue)>{{ $optionLabel }}</option>
                    @endforeach
                </select>
                @break
            @case('time')
                <input type="time" id="{{ $id }}" name="{{ $fieldName }}" value="{{ is_scalar($current) ? $current : '' }}" @required($browserRequired) @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>
                @break
            @case('date')
                <input type="date" id="{{ $id }}" name="{{ $fieldName }}" value="{{ is_scalar($current) ? $current : '' }}" @required($browserRequired) @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>
                @break
            @case('number')
                <input type="number" id="{{ $id }}" name="{{ $fieldName }}" value="{{ is_scalar($current) ? $current : '' }}" min="0" max="{{ $field->max }}" step="1" @required($browserRequired) @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>
                @break
            @case('money')
                <input type="text" inputmode="decimal" id="{{ $id }}" name="{{ $fieldName }}" value="{{ is_scalar($current) ? $current : '' }}" @required($browserRequired) @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>
                @break
            @case('email')
                <input type="email" id="{{ $id }}" name="{{ $fieldName }}" value="{{ is_scalar($current) ? $current : '' }}" maxlength="{{ $field->max }}" autocomplete="off" @required($browserRequired) @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif @if ($error) aria-invalid="true" @endif>
                @break
            @case('url')
                <input type="text" inputmode="url" id="{{ $id }}" name="{{ $fieldName }}" value="{{ is_scalar($current) ? $current : '' }}" maxlength="{{ $field->max }}" @required($browserRequired) @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>
                @break
            @default
                <input type="text" id="{{ $id }}" name="{{ $fieldName }}" value="{{ is_scalar($current) ? $current : '' }}" maxlength="{{ $field->max }}" @required($browserRequired) @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif @if ($error) aria-invalid="true" @endif>
        @endswitch
        @include('admin.fields.help')
    </div>
@endif
