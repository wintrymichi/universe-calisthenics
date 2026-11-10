@extends('layouts.admin')
@use('App\Support\Format')

@section('title', 'Messaggi')
@section('heading', 'Messaggi')
@section('lead', 'I messaggi scritti con il modulo «Scrivici» del sito. Si cancellano da soli dopo '.$retention.' mesi.')

@section('content')
    <p class="help">
        @if ($recipient)
            Ogni nuovo messaggio arriva anche per email a <strong>{{ $recipient }}</strong>: con «Rispondi» scrivi direttamente a chi l'ha mandato.
        @else
            Nessuna email riceve i messaggi: aggiungila in <a href="{{ route('admin.settings.edit') }}">Contatti e impostazioni</a> e pubblica. Intanto i messaggi arrivano solo qui.
        @endif
    </p>

    <form method="get" action="{{ route('admin.messages.index') }}" class="filters" role="search">
        <div>
            <label for="q">Cerca per nome, email o oggetto</label>
            <input type="search" id="q" name="q" value="{{ $search }}" maxlength="100">
        </div>
        <div class="filters__narrow">
            <label for="stato">Mostra</label>
            <select id="stato" name="stato">
                <option value="tutti" @selected($status === 'tutti')>Tutti</option>
                <option value="da-leggere" @selected($status === 'da-leggere')>Da leggere ({{ $unread }})</option>
            </select>
        </div>
        <div class="filters__narrow">
            <button class="btn btn--ghost" type="submit">Cerca</button>
        </div>
    </form>

    @if ($messages->isEmpty())
        <p class="panel">{{ $search !== '' || $status !== 'tutti' ? 'Nessun messaggio trovato.' : 'Ancora nessun messaggio.' }}</p>
    @else
        <div class="table-scroll">
            <table class="table table--stack">
                <thead>
                    <tr>
                        <th scope="col">Messaggio</th>
                        <th scope="col">Da</th>
                        <th scope="col">Arrivato</th>
                        <th scope="col">Stato</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($messages as $message)
                        <tr>
                            <td class="table__title">
                                <div>
                                    <a href="{{ route('admin.messages.show', $message) }}">@if (! $message->isRead())<strong>{{ $message->title() }}</strong>@else{{ $message->title() }}@endif</a>
                                    <span class="table__sub">{{ \Illuminate\Support\Str::limit($message->message, 90) }}</span>
                                </div>
                            </td>
                            <td data-label="Da">
                                <div>
                                    {{ $message->name }}
                                    <span class="table__sub">{{ $message->email }}</span>
                                </div>
                            </td>
                            <td data-label="Arrivato" class="mono">{{ Format::dateTime($message->created_at) }}</td>
                            <td data-label="Stato">
                                @if ($message->isRead())
                                    <span class="badge badge--off">Letto</span>
                                @else
                                    <span class="badge badge--alert">Da leggere</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $messages->links() }}
    @endif
@endsection
