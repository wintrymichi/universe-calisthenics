{{-- Password temporanea appena generata: si mostra una volta sola. --}}
<div class="notice notice--secret" role="status">
    <p><strong>Password temporanea per {{ $for }}</strong></p>
    <code>{{ $password }}</code>
    <p>Dalla di persona o per telefono, non per email o messaggio. Vale {{ \App\Support\TemporaryPassword::VALID_DAYS }} giorni e al primo accesso va cambiata. Quando lasci questa pagina non la vedrai più: se si perde, ne generi una nuova.</p>
</div>
