@use('App\Content\Blueprints')
@use('App\Support\Format')
@use('App\Support\Text')
@php
    $group = $data['gruppo'] ?? 'tutti';
    $plans = $content->plans($group);
    $toVerifyCount = count(array_filter($plans, fn ($plan) => $plan['da_verificare'] ?? false));
    $toVerify = $toVerifyCount > 0;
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
            <span class="stamp">{{ $toVerifyCount < count($plans) ? 'Alcuni prezzi e contenuti da verificare' : 'Prezzi e contenuti da verificare' }}</span>
        @endif
    </div>
    @if (! empty($data['testo']))
        <p class="section__intro">{{ Text::format($data['testo']) }}</p>
    @endif

    @if ($plans === [])
        <p class="empty">{{ Text::inline('[Abbonamenti da inserire]') }}</p>
    @elseif (($data['stile'] ?? 'completo') === 'tabella')
        <div class="table-scroll">
            <table class="data-table data-table--stack data-table--plans">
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
                            // Il primo prezzo è quello pieno; gli altri (per esempio "Studenti") vengono dopo.
                            $variants = array_values(array_filter((array) ($plan['varianti'] ?? []), fn ($variant) => is_array($variant) && ($variant['prezzo'] ?? null) !== null));
                        @endphp
                        <tr>
                            <td class="strong">{{ $plan['nome'] ?? '' }}@if ($plan['da_verificare'] ?? false) <mark class="todo">da verificare</mark>@endif</td>
                            <td class="plan-duration">{{ Text::inline($plan['durata'] ?? '') }}</td>
                            <td class="num">
                                @forelse ($variants as $index => $variant)
                                    @if ($index === 0)
                                        {{ Format::chf($variant['prezzo']) }}
                                    @else
                                        <span class="price-alt">{{ ($variant['etichetta'] ?? '') ?: 'Altro prezzo' }} <span class="price-alt__amount">{{ Format::chf($variant['prezzo']) }}</span></span>
                                    @endif
                                @empty
                                    {{ Text::inline('[da inserire]') }}
                                @endforelse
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
                        @include('site.partials.plan', ['plan' => $plan, 'heading' => $showGroups ? 'h4' : 'h3'])
                    @endforeach
                </div>
            </div>
        @endforeach
    @endif

    @if ($link && ! empty($data['link_testo']))
        <p class="section__more"><a href="{{ $link }}">{{ $data['link_testo'] }}</a></p>
    @endif
</section>
