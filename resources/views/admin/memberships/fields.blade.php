@use('App\Models\Membership')
{{--
    Campi di un abbonamento: nel modulo dell'abbonamento ($prefix vuoto) e nella sezione
    «Abbonamento» del modulo «Nuovo cliente» ($prefix 'membership', facoltativa).
    Scegliendo un piano, il pannello propone tipo, entrate e fine dalla sua «Durata» (resources/js/admin.js).
--}}
@php
    $prefix ??= '';
    $optional = $prefix !== '';
    $name = fn (string $field) => $prefix !== '' ? $prefix.'['.$field.']' : $field;
    $key = fn (string $field) => $prefix !== '' ? $prefix.'.'.$field : $field;
    $id = fn (string $field) => $prefix !== '' ? $prefix.'_'.$field : $field;
    $locked = $membership && $membership->entriesUsed() > 0;
    $planId = old($key('plan_id'), $membership?->plan_id);
    $kind = $locked ? $membership->kind : old($key('kind'), $membership?->kind ?? Membership::KIND_PERIOD);
    $groups = collect($plans)->groupBy(fn ($plan) => $plan['gruppo'] ?: 'Altri');
@endphp
<div class="fields" data-membership-fields>
    <div class="field @error($key('plan_id')) field--error @enderror">
        <label for="{{ $id('plan_id') }}">Abbonamento @unless ($optional)<span class="req">obbligatorio</span>@endunless</label>
        <select id="{{ $id('plan_id') }}" name="{{ $name('plan_id') }}" data-membership-plan @unless ($optional) required @endunless aria-describedby="{{ $id('plan_id') }}_help">
            <option value="">{{ $optional ? 'Nessun abbonamento' : 'Scegli…' }}</option>
            @foreach ($groups as $group => $items)
                <optgroup label="{{ $group }}">
                    @foreach ($items as $plan)
                        <option value="{{ $plan['id'] }}" @selected($planId === $plan['id'])
                            @if ($plan['kind']) data-kind="{{ $plan['kind'] }}" @endif
                            @if ($plan['entries']) data-entries="{{ $plan['entries'] }}" @endif
                            @if ($plan['months']) data-months="{{ $plan['months'] }}" @endif
                            @if ($plan['days']) data-days="{{ $plan['days'] }}" @endif
                        >{{ $plan['nome'] }}@if ($plan['durata'] !== '') · {{ $plan['durata'] }}@endif</option>
                    @endforeach
                </optgroup>
            @endforeach
            @if ($membership?->plan_id && ! isset($plans[$membership->plan_id]))
                <option value="{{ $membership->plan_id }}" @selected($planId === $membership->plan_id)>{{ $membership->name }} (non più nell'elenco)</option>
            @endif
        </select>
        <p class="help" id="{{ $id('plan_id') }}_help">
            @if (empty($plans))
                L'elenco è vuoto: aggiungi i piani in «Abbonamenti e prezzi».
            @else
                I piani di «Abbonamenti e prezzi», anche quelli nascosti dal sito.@if ($optional) Puoi anche assegnarlo più tardi dalla pagina del cliente.@endif
            @endif
        </p>
        @error($key('plan_id'))<p class="error-text">{{ $message }}</p>@enderror
    </div>
    <div class="field field--half @error($key('kind')) field--error @enderror">
        <label for="{{ $id('kind') }}">Tipo</label>
        @if ($locked)
            <p id="{{ $id('kind') }}"><strong>{{ $membership->kindLabel() }}</strong></p>
            <p class="help">Non si cambia: ci sono già entrate registrate.</p>
        @else
            <select id="{{ $id('kind') }}" name="{{ $name('kind') }}" data-membership-kind>
                @foreach (Membership::KINDS as $value => $label)
                    <option value="{{ $value }}" @selected($kind === $value)>{{ $label }}</option>
                @endforeach
            </select>
        @endif
        @error($key('kind'))<p class="error-text">{{ $message }}</p>@enderror
    </div>
    @if (! $locked || $kind === Membership::KIND_ENTRIES)
    <div class="field field--half @error($key('entries_total')) field--error @enderror" data-membership-only="{{ Membership::KIND_ENTRIES }}">
        <label for="{{ $id('entries_total') }}">Numero di entrate</label>
        <input type="number" id="{{ $id('entries_total') }}" name="{{ $name('entries_total') }}" value="{{ old($key('entries_total'), $membership?->entries_total) }}" min="{{ max(1, $membership?->entriesUsed() ?? 0) }}" max="999" inputmode="numeric">
        @if ($membership && $membership->entriesUsed() > 0)
            <p class="help">Già usate: {{ $membership->entriesUsed() }}.</p>
        @endif
        @error($key('entries_total'))<p class="error-text">{{ $message }}</p>@enderror
    </div>
    @endif
    <div class="field field--half @error($key('starts_on')) field--error @enderror">
        <label for="{{ $id('starts_on') }}">Valido dal</label>
        <input type="date" id="{{ $id('starts_on') }}" name="{{ $name('starts_on') }}" value="{{ old($key('starts_on'), $membership?->starts_on?->format('Y-m-d') ?? now()->format('Y-m-d')) }}" data-membership-start>
        @error($key('starts_on'))<p class="error-text">{{ $message }}</p>@enderror
    </div>
    <div class="field field--half @error($key('ends_on')) field--error @enderror">
        <label for="{{ $id('ends_on') }}">Valido fino al</label>
        <input type="date" id="{{ $id('ends_on') }}" name="{{ $name('ends_on') }}" value="{{ old($key('ends_on'), $membership?->ends_on?->format('Y-m-d')) }}" data-membership-end aria-describedby="{{ $id('ends_on') }}_help">
        <p class="help" id="{{ $id('ends_on') }}_help">Obbligatoria per gli abbonamenti a tempo. Per quelli a entrate è la scadenza: lasciala vuota se le entrate non scadono.</p>
        @error($key('ends_on'))<p class="error-text">{{ $message }}</p>@enderror
    </div>
</div>
