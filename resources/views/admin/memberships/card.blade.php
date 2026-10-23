@use('App\Support\Format')
{{-- Un abbonamento nella pagina del cliente. Per quelli a entrate: registrazione e storico delle entrate. --}}
@php
    $period = Format::period($membership->starts_on?->format('Y-m-d'), $membership->ends_on?->format('Y-m-d'));
    $days = $membership->daysLeftText();
    $errorsHere = old('membership_id') === $membership->getKey();
@endphp
<div class="membership {{ $open ? '' : 'membership--past' }}">
    <div class="membership__head">
        <div>
            <div class="rows__title">{{ $membership->title() }}</div>
            <div class="rows__sub">
                {{ $membership->kindLabel() }} · {{ ucfirst($period) }}@if ($days !== '' && $membership->isActive()) · {{ $days }}@endif
            </div>
        </div>
        <div class="rows__actions">
            @include('admin.memberships.status', ['membership' => $membership])
            <a class="btn btn--ghost btn--small" href="{{ route('admin.memberships.edit', [$client, $membership]) }}">Modifica</a>
        </div>
    </div>

    @if ($membership->isEntries())
        <p class="membership__count">
            <strong>{{ $membership->entriesLeft() }}</strong> {{ $membership->entriesLeft() === 1 ? 'entrata rimasta' : 'entrate rimaste' }}
            su {{ $membership->entries_total }} · usate {{ $membership->entriesUsed() }}
        </p>

        @if ($open && $membership->entriesLeft() > 0)
            <form method="post" action="{{ route('admin.memberships.entries.store', [$client, $membership]) }}" class="filters membership__add">
                @csrf
                <input type="hidden" name="membership_id" value="{{ $membership->getKey() }}">
                <div class="filters__narrow @if ($errorsHere) @error('used_on') field--error @enderror @endif">
                    <label for="used_on_{{ $membership->getKey() }}">Data dell'entrata</label>
                    <input type="date" id="used_on_{{ $membership->getKey() }}" name="used_on" value="{{ $errorsHere ? old('used_on') : now()->format('Y-m-d') }}" max="{{ now()->format('Y-m-d') }}" required>
                    @if ($errorsHere)
                        @error('used_on')<p class="error-text">{{ $message }}</p>@enderror
                    @endif
                </div>
                <div class="filters__narrow">
                    <button class="btn" type="submit">Registra entrata</button>
                </div>
            </form>
        @endif

        @if ($membership->entries->isNotEmpty())
            <details class="membership__entries" @if ($open) open @endif>
                <summary>Entrate registrate ({{ $membership->entries->count() }})</summary>
                <ul class="rows">
                    @foreach ($membership->entries as $entry)
                        <li>
                            <div class="rows__main">
                                <div class="mono">{{ Format::date($entry->used_on) }}</div>
                                <div class="rows__sub">Registrata da {{ $entry->recorder?->fullName() ?? 'un account eliminato' }} il {{ Format::dateTime($entry->created_at) }}</div>
                            </div>
                            <div class="rows__actions">
                                <form method="post" action="{{ route('admin.memberships.entries.destroy', [$client, $membership, $entry]) }}" data-confirm="Togliere l'entrata del {{ Format::date($entry->used_on) }}? Torna disponibile al cliente.">
                                    @csrf
                                    @method('delete')
                                    <button class="btn btn--ghost btn--small" type="submit">Togli</button>
                                </form>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </details>
        @endif
    @endif
</div>
