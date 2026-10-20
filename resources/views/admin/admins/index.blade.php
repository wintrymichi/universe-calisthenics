@extends('layouts.admin')
@use('App\Support\Format')

@section('title', 'Amministratori')
@section('heading', 'Amministratori')
@section('lead', 'Chi può modificare il sito e le schede. Tutti usano la verifica in due passaggi. Gli amministratori non si eliminano ma si disattivano, così nel registro resta chi ha fatto cosa. Ogni azione qui chiede di riscrivere la tua password.')

@section('content')
    @if ($temporaryPassword && $temporaryFor)
        @include('admin.partials.temporary-password', ['for' => $temporaryFor, 'password' => $temporaryPassword])
    @endif

    <div class="toolbar">
        <a class="btn" href="{{ route('admin.admins.create') }}">Nuovo amministratore</a>
    </div>

    <ul class="rows">
        @foreach ($admins as $admin)
            @php
                $isMe = $admin->is(auth()->user());
            @endphp
            <li>
                <div class="rows__main">
                    <div class="rows__title">{{ $admin->fullName() }}@if ($isMe) (tu)@endif</div>
                    <div class="rows__sub">
                        {{ $admin->email }}
                        · ultimo accesso {{ $admin->last_login_at ? Format::dateTime($admin->last_login_at) : 'mai' }}
                        @if (! $admin->is_active)
                            <span class="badge badge--off">Disattivato</span>
                        @elseif ($admin->must_change_password)
                            <span class="badge badge--draft">Primo accesso da fare</span>
                        @elseif (! $admin->hasConfirmedTwoFactor())
                            <span class="badge badge--draft">2FA da attivare</span>
                        @else
                            <span class="badge badge--live">2FA attiva</span>
                        @endif
                    </div>
                </div>
                @unless ($isMe)
                    <div class="rows__actions">
                        @if ($admin->is_active)
                            <form method="post" action="{{ route('admin.admins.password', $admin) }}" data-confirm="Generare una nuova password temporanea per {{ $admin->first_name }}? Quella attuale smette di funzionare.">
                                @csrf
                                <button class="btn btn--ghost btn--small" type="submit">Nuova password temporanea</button>
                            </form>
                            @if ($admin->hasConfirmedTwoFactor())
                                <form method="post" action="{{ route('admin.admins.two-factor', $admin) }}" data-confirm="Azzerare la verifica in due passaggi di {{ $admin->first_name }}? Riceverà anche una nuova password temporanea; al prossimo accesso riattiverà la 2FA con il telefono.">
                                    @csrf
                                    <button class="btn btn--ghost btn--small" type="submit">Azzera 2FA</button>
                                </form>
                            @endif
                        @endif
                        <form method="post" action="{{ route('admin.admins.status', $admin) }}" @if ($admin->is_active) data-confirm="Disattivare {{ $admin->first_name }}? Non potrà più accedere al pannello." @endif>
                            @csrf
                            <button class="btn {{ $admin->is_active ? 'btn--danger' : 'btn--ghost' }} btn--small" type="submit">{{ $admin->is_active ? 'Disattiva' : 'Riattiva' }}</button>
                        </form>
                    </div>
                @endunless
            </li>
        @endforeach
    </ul>
@endsection
