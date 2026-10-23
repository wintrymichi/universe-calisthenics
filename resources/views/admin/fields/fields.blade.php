{{--
    Campi generati da App\Content\Field.
    $fields, $values, $name ("data" o "data[righe][0]"), $dot ("data" o "data.righe.0"),
    $upload / $uploadDot (stesso percorso sotto "upload"), $hasOld, $library (foto disponibili), $inRow (campi di una riga di ripetitore).
--}}
<div class="fields">
    @foreach ($fields as $field)
        @include('admin.fields.field', [
            'field' => $field,
            'value' => array_key_exists($field->name, $values) ? $values[$field->name] : $field->default,
            'fieldName' => $name.'['.$field->name.']',
            'fieldDot' => $dot.'.'.$field->name,
            'fieldUpload' => $upload.'['.$field->name.']',
            'fieldUploadDot' => $uploadDot.'.'.$field->name,
            'inRow' => $inRow ?? false,
        ])
    @endforeach
</div>
