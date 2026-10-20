@use('App\Content\Blueprints')
@use('App\Support\Format')
@use('App\Support\Text')
@php
    $group = $data['gruppo'] ?? 'tutti';
    $plans = $content->plans($group);
    $toVerifyCount = count(array_filter($plans, fn ($plan) => $plan['da_verificare'] ?? false));
    $toVerify = $toVerifyCount > 0;
    // Se è tutto da verificare basta l'avviso in testa; altrimenti si segnano le singole voci.
    $markEach = $toVerify && $toVerifyCount < count($plans);
    $groups = collect(Blueprints::PLAN_GROUPS)
        ->map(fn ($label, $key) => array_values(array_filter($plans, fn ($plan) => ($plan['gruppo'] ?? 'abbonamenti') === $key)))
        ->filter();
    $showGroups = $groups->count() > 1;
    $link = Text::url($data['link_url'] ?? null);
@endphp
<section class="section wrap" @if ($id) id="{{ $id }}" @endif>
    <div class="section__head">
        <{{ $heading }} class="section__title">{{ Text::inline(($data['titolo'] ?? '') ?: 'Abbonamenti') }}</{{ $heading }}>
        @if ($toVerify)
            <span class="stamp">{{ $markEach ? 'Alcuni prezzi da verificare' : 'Prezzi da verificare' }}</span>
        @endif
    </div>
    @if (! empty($data['testo']))
        <p class="section__intro">{{ Text::format($data['testo']) }}</p>
    @endif

    @if ($plans === [])
        <p class="empty">{{ Text::inline('[Abbonamenti da inserire]') }}</p>
    @elseif (($data['stile'] ?? 'completo') === 'tabella')
        <div class="table-scroll">
            <table class="data-table">
                <caption class="visually-hidden">Abbonamenti e prezzi</caption>
                <thead>
                    <tr>
                        <th scope="col">Abbonamento</th>
                        <th scope="col">Durata</th>
                        <th scope="col" class="num">Prezzo</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($plans as $plan)
                        @php
                            $prices = array_map(fn ($variant) => (float) $variant['prezzo'], array_filter((array) ($plan['varianti'] ?? []), fn ($variant) => is_array($variant) && ($variant['prezzo'] ?? null) !== null));
                        @endphp
                        <tr>
                            <td class="strong">{{ $plan['nome'] ?? '' }}@if ($markEach && ($plan['da_verificare'] ?? false)) <mark class="todo">da verificare</mark>@endif</td>
                            <td>{{ $plan['durata'] ?? '' }}</td>
                            <td class="num">
                                @if ($prices === [])
                                    {{ Text::inline('[da inserire]') }}
                                @else
                                    {{ count($prices) > 1 ? 'da ' : '' }}{{ Format::chf(min($prices)) }}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        @foreach ($groups as $key => $items)
            <div class="plan-group">
                @if ($showGroups)
                    <h3 class="plan-group__title">{{ Blueprints::PLAN_GROUPS[$key] }}</h3>
                @endif
                <div class="plans">
                    @foreach ($items as $plan)
                        @include('site.partials.plan', ['plan' => $plan, 'heading' => $showGroups ? 'h4' : 'h3', 'markItem' => $markEach])
                    @endforeach
                </div>
            </div>
        @endforeach
    @endif

    @if ($link && ! empty($data['link_testo']))
        <p class="section__more"><a href="{{ $link }}">{{ $data['link_testo'] }}</a></p>
    @endif
</section>
