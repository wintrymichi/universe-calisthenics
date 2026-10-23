@extends('layouts.admin')

@php
    $title = $client ? 'Modifica '.$client->fullName() : 'Nuovo cliente';
@endphp

@section('title', $title)
@section('crumbs')
    <li><a href="{{ route('admin.clients.index') }}">Clienti</a></li>
    @if ($client)
        <li><a href="{{ route('admin.clients.show', $client) }}">{{ $client->fullName() }}</a></li>
        <li>Modifica</li>
    @else
        <li>Nuovo cliente</li>
    @endif
@endsection
@section('heading', $title)
@if (! $client)
    @section('lead', 'Del cliente si salvano nome, cognome, email e il suo abbonamento. Dopo il salvataggio vedrai una password temporanea da dargli: vale 7 giorni e va cambiata al primo accesso.')
@endif

@section('content')
    <form method="post" action="{{ $client ? route('admin.clients.update', $client) : route('admin.clients.store') }}" class="form panel">
        @csrf
        @if ($client)
            @method('put')
        @endif
        <div class="fields">
            <div class="field field--half @error('first_name') field--error @enderror">
                <label for="first_name">Nome<span class="req">obbligatorio</span></label>
                <input type="text" id="first_name" name="first_name" value="{{ old('first_name', $client?->first_name) }}" maxlength="80" autocomplete="off" required>
                @error('first_name')<p class="error-text">{{ $message }}</p>@enderror
            </div>
            <div class="field field--half @error('last_name') field--error @enderror">
                <label for="last_name">Cognome<span class="req">obbligatorio</span></label>
                <input type="text" id="last_name" name="last_name" value="{{ old('last_name', $client?->last_name) }}" maxlength="80" autocomplete="off" required>
                @error('last_name')<p class="error-text">{{ $message }}</p>@enderror
            </div>
            <div class="field @error('email') field--error @enderror">
                <label for="email">Email<span class="req">obbligatorio</span></label>
                <input type="email" id="email" name="email" value="{{ old('email', $client?->email) }}" maxlength="190" autocomplete="off" required aria-describedby="email_help">
                <p class="help" id="email_help">Serve al cliente per accedere e per ricevere il link se dimentica la password.</p>
                @error('email')<p class="error-text">{{ $message }}</p>@enderror
            </div>
        </div>
        @unless ($client)
            <h2 class="panel__title">Abbonamento</h2>
            @include('admin.memberships.fields', ['prefix' => 'membership', 'membership' => null, 'plans' => $plans])
        @endunless
        <div class="form-actions">
            <button class="btn" type="submit">{{ $client ? 'Salva' : 'Crea il cliente' }}</button>
            <a href="{{ $client ? route('admin.clients.show', $client) : route('admin.clients.index') }}">Annulla</a>
        </div>
    </form>
@endsection
