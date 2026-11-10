@extends('layouts.admin')
@use('App\Support\Format')

@section('title', $message->title())
@section('crumbs')
    <li><a href="{{ route('admin.messages.index') }}">Messaggi</a></li>
    <li>{{ $message->title() }}</li>
@endsection
@section('heading', $message->title())

@section('content')
    <dl class="details-list">
        <dt>Da</dt>
        <dd>{{ $message->name }}</dd>
        <dt>Email</dt>
        <dd><a href="mailto:{{ str_replace('%40', '@', rawurlencode($message->email)) }}">{{ $message->email }}</a></dd>
        @if ($message->phone)
            <dt>Telefono</dt>
            <dd><a href="tel:{{ preg_replace('/[^0-9+]/', '', $message->phone) }}">{{ $message->phone }}</a></dd>
        @endif
        <dt>Interesse</dt>
        <dd>{{ $message->interestLabel() }}</dd>
        @if ($message->subject)
            <dt>Oggetto</dt>
            <dd>{{ $message->subject }}</dd>
        @endif
        <dt>Arrivato</dt>
        <dd>{{ Format::dateTime($message->created_at) }}</dd>
        <dt>Letto</dt>
        <dd>{{ Format::dateTime($message->read_at) }}@if ($message->reader), {{ $message->reader->first_name }}@endif</dd>
    </dl>

    <section class="panel">
        <h2 class="panel__title">Messaggio</h2>
        <p class="message-text">{!! nl2br(e($message->message), false) !!}</p>
    </section>

    <div class="toolbar">
        <a class="btn btn--small" href="mailto:{{ str_replace('%40', '@', rawurlencode($message->email)) }}?subject={{ rawurlencode($replySubject) }}">Rispondi via email</a>
        <form method="post" action="{{ route('admin.messages.unread', $message) }}" class="inline-form">
            @csrf
            <button class="btn btn--ghost btn--small" type="submit">Segna come da leggere</button>
        </form>
        <form method="post" action="{{ route('admin.messages.destroy', $message) }}" class="inline-form" data-confirm="Eliminare il messaggio? Non si può recuperare.">
            @csrf
            @method('DELETE')
            <button class="btn btn--danger btn--small" type="submit">Elimina</button>
        </form>
    </div>
@endsection
