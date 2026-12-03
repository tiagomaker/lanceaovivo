@extends('errors.layout')
@section('code', '419')
@section('kicker', 'Fim do primeiro tempo')
@section('title', 'A página expirou')
@section('message', 'Ela ficou aberta muito tempo sem uso e, por segurança, o envio não valeu. Volte, recarregue a página e tente de novo.')
@section('actions')
    <button class="button primary" type="button" onclick="history.length > 1 ? history.back() : location.reload()">Voltar e tentar de novo</button>
    <a class="button secondary" href="/">Ir para os jogos</a>
@endsection
