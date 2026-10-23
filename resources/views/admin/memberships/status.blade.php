@use('App\Models\Membership')
{{-- Stato di un abbonamento in un badge: in corso, in scadenza (14 giorni), non ancora iniziato, finito. --}}
@php
    $status = $membership->status();
    $days = $membership->daysLeft();
@endphp
@if ($status === Membership::STATUS_ACTIVE && $days !== null && $days <= 14)
    <span class="badge badge--alert">In scadenza</span>
@elseif ($status === Membership::STATUS_ACTIVE)
    <span class="badge badge--live">In corso</span>
@elseif ($status === Membership::STATUS_UPCOMING)
    <span class="badge badge--draft">Non ancora iniziato</span>
@elseif ($status === Membership::STATUS_USED_UP)
    <span class="badge badge--off">Entrate finite</span>
@else
    <span class="badge badge--off">Scaduto</span>
@endif
