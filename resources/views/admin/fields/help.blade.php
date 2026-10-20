@if ($field->help !== '')
    <p class="help" id="{{ $id }}_help">{{ $field->help }}</p>
@endif
@if ($error)
    <p class="error-text" id="{{ $id }}_error">{{ $error }}</p>
@endif
