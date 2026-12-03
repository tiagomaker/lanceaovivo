@extends('errors.layout')
@section('code', (string) ($exception?->getStatusCode() ?? 500))
@section('kicker', 'Falta nossa')
@section('title', 'Algo deu errado')
@section('message', 'Tivemos um problema aqui do nosso lado e ele já foi registrado. Tente de novo em instantes.')
@section('actions')
    <button class="button primary" type="button" onclick="location.reload()">Tentar de novo</button>
    <a class="button secondary" href="/">Ir para os jogos</a>
@endsection
