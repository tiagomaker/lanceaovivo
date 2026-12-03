@extends('errors.layout')
@php
    $reason = $exception?->getMessage();
    $reason = $reason && $reason !== 'This action is unauthorized.' && $reason !== 'Forbidden' ? __($reason) : null;
@endphp
@section('code', '403')
@section('kicker', 'Área restrita')
@section('title', 'Sem acesso')
@section('message', 'Você não tem permissão para ver esta página. Se acha que deveria ter, fale com quem cuida do painel.')
@if ($reason)
    @section('detail', $reason)
@endif
