@use('App\Support\Format')
@use('App\Support\Text')
{{-- Una scheda pubblicata: solo la versione che il cliente può vedere. --}}
@php
    $data = (array) $plan->published;
    $days = array_values(array_filter((array) ($data['days'] ?? []), 'is_array'));
    $period = Format::period($data['starts_on'] ?? null, $data['ends_on'] ?? null);
    $heading ??= 'h2';
    $fileUrl ??= fn ($file) => route('client.plans.files.show', [$plan, $file]);
    $subheading = $heading === 'h1' ? 'h2' : 'h3';
@endphp
<article class="workout">
    <header class="workout__head">
        @isset($label)
            <p class="workout__label">{{ $label }}</p>
        @endisset
        <{{ $heading }} class="workout__title">{{ $data['title'] ?? 'Scheda' }}</{{ $heading }}>
        <p class="workout__meta">
            @if ($period !== '')
                <span>{{ ucfirst($period) }}</span>
            @endif
            @if (! empty($data['trainer']))
                <span>Allenatore: {{ $data['trainer'] }}</span>
            @endif
            <span>Aggiornata il {{ Format::date($plan->published_at) }}</span>
        </p>
    </header>

    @if (! empty($data['notes']))
        <div class="workout__notes">
            <p>{{ Text::format($data['notes']) }}</p>
        </div>
    @endif

    @foreach ($days as $day)
        @php
            $exercises = array_values(array_filter((array) ($day['exercises'] ?? []), 'is_array'));
        @endphp
        <section class="workout-day">
            <{{ $subheading }} class="workout-day__title">{{ ($day['name'] ?? '') ?: 'Giorno '.$loop->iteration }}</{{ $subheading }}>
            <ol class="exercises">
                @foreach ($exercises as $exercise)
                    @php
                        $dose = [];
                        $sets = trim((string) ($exercise['sets'] ?? ''));
                        $reps = trim((string) ($exercise['reps'] ?? ''));
                        $rest = trim((string) ($exercise['rest'] ?? ''));
                        if ($sets !== '' && $reps !== '') {
                            $dose[] = $sets.' × '.$reps;
                        } elseif ($sets !== '') {
                            $dose[] = $sets.' serie';
                        } elseif ($reps !== '') {
                            $dose[] = $reps;
                        }
                        if ($rest !== '') {
                            $dose[] = 'recupero '.$rest;
                        }
                    @endphp
                    <li class="exercise">
                        <span class="exercise__num" aria-hidden="true">{{ $loop->iteration }}</span>
                        <span class="exercise__name">{{ $exercise['name'] ?? '' }}</span>
                        <span class="exercise__dose">{{ implode(' · ', $dose) }}</span>
                        @if (! empty($exercise['notes']))
                            <span class="exercise__notes">{{ $exercise['notes'] }}</span>
                        @endif
                    </li>
                @endforeach
            </ol>
        </section>
    @endforeach

    @if ($days === [] && $files->isEmpty())
        <p class="empty">La scheda non ha ancora esercizi.</p>
    @endif

    @if ($files->isNotEmpty())
        <section class="files">
            <{{ $subheading }} class="workout-day__title">Allegati</{{ $subheading }}>
            <ul>
                @foreach ($files as $file)
                    <li>
                        <a href="{{ $fileUrl($file) }}">{{ $file->original_name }}</a>
                        <span class="mono">{{ strtoupper(pathinfo($file->path, PATHINFO_EXTENSION)) }} · {{ $file->humanSize() }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</article>
