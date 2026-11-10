@use('App\Support\Format')
@use('App\Support\Text')
{{-- Una scheda pubblicata: solo la versione che il cliente può vedere, con il PDF sfogliabile nella pagina. --}}
@php
    $data = (array) $plan->published;
    $period = Format::period($data['starts_on'] ?? null, $data['ends_on'] ?? null);
    $heading ??= 'h2';
    $pdfUrl ??= fn ($file) => route('client.plans.pdf', $plan);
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

    @if ($pdf)
        <section class="plan-pdf" aria-label="PDF della scheda">
            <div class="plan-pdf__bar">
                <p class="plan-pdf__name">
                    <span class="plan-pdf__icon" aria-hidden="true">PDF</span>
                    <span>{{ $pdf->original_name }} <span class="mono">· {{ $pdf->humanSize() }}</span></span>
                </p>
                <div class="plan-pdf__zoom" data-pdf-zoom hidden>
                    <button class="btn btn--ghost btn--small" type="button" data-pdf-zoom-out aria-label="Rimpicciolisci">−</button>
                    <span class="mono" data-pdf-zoom-level aria-live="polite">100%</span>
                    <button class="btn btn--ghost btn--small" type="button" data-pdf-zoom-in aria-label="Ingrandisci">+</button>
                </div>
                <a class="btn" href="{{ $pdfUrl($pdf) }}" download>Scarica il PDF</a>
            </div>
            <div class="plan-pdf__viewer" data-pdf-viewer data-src="{{ $pdfUrl($pdf) }}" data-title="{{ $data['title'] ?? 'Scheda' }}">
                <p class="plan-pdf__status" data-pdf-status>Per sfogliare la scheda qui serve JavaScript: puoi sempre aprirla con «Scarica il PDF».</p>
            </div>
        </section>
        @vite('resources/js/pdf-viewer.js')
    @else
        <p class="empty">Il PDF di questa scheda non è ancora disponibile. Chiedi al tuo allenatore.</p>
    @endif
</article>
