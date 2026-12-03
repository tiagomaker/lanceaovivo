@extends('errors.layout')
@section('code', '401')
@section('kicker', 'Impedimento')
@section('title', 'Entre para continuar')
@section('message', 'Esta página é só para quem tem conta. Entre com seu e-mail e senha e tente de novo.')
@section('actions')
    <a class="button primary" href="/login">Entrar</a>
    <a class="button secondary" href="/">Ir para os jogos</a>
@endsection
