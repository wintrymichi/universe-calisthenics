@use('App\Support\Text')
@php
    $rows = array_values(array_filter((array) ($settings['orari_apertura'] ?? []), 'is_array'));
@endphp
<div class="hours">
    <h3 class="hours__title">Orari di apertura</h3>
    @if ($rows)
        <dl>
            @foreach ($rows as $row)
                <div>
                    <dt>{{ $row['giorni'] ?? '' }}</dt>
                    <dd>{{ $row['orario'] ?? '' }}</dd>
                </div>
            @endforeach
        </dl>
    @else
        <p>{{ Text::inline('[Orari di apertura da inserire]') }}</p>
    @endif
    @if (! empty($settings['nota_orari']))
        <p class="hours__note">{{ Text::format($settings['nota_orari']) }}</p>
    @endif
    @if (! empty($settings['orari_da_verificare']))
        <p class="stamp hours__stamp">Orari di apertura da verificare</p>
    @endif
</div>
