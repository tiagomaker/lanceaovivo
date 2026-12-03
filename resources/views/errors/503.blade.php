@extends('errors.layout')
@section('code', '503')
@section('kicker', 'Intervalo')
@section('title', 'Voltamos já')
@section('message', 'O site está em uma manutenção rápida. Em instantes a bola volta a rolar.')
@section('actions')
    <button class="button primary" type="button" onclick="location.reload()">Tentar de novo</button>
@endsection
