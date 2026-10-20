@if (session('status'))
    <p class="notice" role="status">{{ session('status') }}</p>
@endif
@if ($errors->any())
    <div class="notice notice--error" role="alert">
        <p>{{ $errors->count() === 1 ? 'Controlla questo punto:' : 'Controlla questi punti:' }}</p>
        <ul>
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </div>
@endif
