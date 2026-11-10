@use('App\Support\Format')
@use('App\Support\Text')
@php
    $schedule = $content->schedule();
    $days = collect($schedule['items'])->groupBy(fn ($lesson) => (string) ($lesson['giorno'] ?? ''));
    $hasTrainer = collect($schedule['items'])->contains(fn ($lesson) => ! empty($lesson['istruttore']));
    $hasSeats = collect($schedule['items'])->contains(fn ($lesson) => ! empty($lesson['posti']));
    $hasNotes = collect($schedule['items'])->contains(fn ($lesson) => ! empty($lesson['note']));
    $columns = 2 + (int) $hasTrainer + (int) $hasSeats + (int) $hasNotes;
@endphp
<section class="section wrap" @if ($id) id="{{ $id }}" @endif>
    <div class="section__head">
        <{{ $heading }} class="section__title">{{ Text::inline(($data['titolo'] ?? '') ?: 'Orari dei corsi') }}</{{ $heading }}>
        @if ($schedule['da_verificare'])
            <span class="stamp">Orari da verificare</span>
        @endif
    </div>
    @if (! empty($data['testo']))
        <p class="section__intro">{{ Text::format($data['testo']) }}</p>
    @endif

    @if ($days->isEmpty())
        <p class="empty">{{ Text::inline('[Orari dei corsi da inserire]') }}</p>
    @else
        <div class="table-scroll">
            <table class="data-table data-table--stack data-table--schedule @if ($columns > 3) data-table--wide @endif">
                <caption class="visually-hidden">Lezioni di ogni settimana, per giorno</caption>
                <thead>
                    <tr>
                        <th scope="col">Ora</th>
                        <th scope="col">Corso</th>
                        @if ($hasTrainer)<th scope="col">Allenatore</th>@endif
                        @if ($hasSeats)<th scope="col" class="num">Posti</th>@endif
                        @if ($hasNotes)<th scope="col">Note</th>@endif
                    </tr>
                </thead>
                @foreach ($days as $day => $lessons)
                    <tbody class="schedule-day">
                        <tr>
                            <th scope="rowgroup" colspan="{{ $columns }}">{{ Format::day($day) }}</th>
                        </tr>
                        @foreach ($lessons as $lesson)
                            <tr>
                                <td class="mono">{{ $lesson['inizio'] ?? '' }}–{{ $lesson['fine'] ?? '' }}</td>
                                <td class="strong">{{ Text::inline($lesson['corso'] ?? '') }}</td>
                                @if ($hasTrainer)<td data-label="Allenatore">{{ $lesson['istruttore'] ?? '' }}</td>@endif
                                @if ($hasSeats)<td class="num" data-label="Posti">{{ $lesson['posti'] ?? '' }}</td>@endif
                                @if ($hasNotes)<td data-label="Note">{{ Text::inline($lesson['note'] ?? '') }}</td>@endif
                            </tr>
                        @endforeach
                    </tbody>
                @endforeach
            </table>
        </div>
    @endif

    @if (! empty($schedule['nota']))
        <p class="note">{{ Text::format($schedule['nota']) }}</p>
    @endif

    @if ($data['mostra_apertura'] ?? false)
        @include('site.partials.hours', ['settings' => $content->settings()])
    @endif
</section>
