@extends('layouts.error')

{{-- Prima dell'apertura il sito è chiuso con un messaggio di attesa (scripts/hosting: il file
     storage/framework/apertura c'è finché non si lancia pubblica.sh --apri). --}}
@if (is_file(storage_path('framework/apertura')))
    @section('title', 'Il nuovo sito arriva a breve')
    @section('message', 'Stiamo preparando il nuovo sito di '.config('app.name').'. Torna a trovarci tra poco.')
@else
    @section('code', '503')
    @section('title', 'Sito in manutenzione')
    @section('message', 'Stiamo aggiornando il sito. Riprova tra qualche minuto.')
@endif
