@extends('layouts.preview')

@section('title', $plan->title())
@section('bar', 'Così '.$client->first_name.' vedrà la scheda dopo la pubblicazione.')
@section('actions')
    <a class="btn" href="{{ route('admin.plans.edit', [$client, $plan]) }}">Torna alla scheda</a>
@endsection

@section('content')
    @include('client.plans.workout', [
        'plan' => $preview,
        'files' => $files,
        'heading' => 'h1',
        'label' => 'Scheda di '.$client->fullName(),
        'fileUrl' => fn ($file) => route('admin.plans.files.show', [$client, $plan, $file]),
    ])
@endsection
