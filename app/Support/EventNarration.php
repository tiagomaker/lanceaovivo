<?php

namespace App\Support;

use App\Enums\EventType;

/** Narration written for a lance when nobody typed any: a quick button in the panel, or a feed that sent no text. */
class EventNarration
{
    public static function make(EventType $type, ?string $team, ?string $player, ?string $related): string
    {
        $who = $player ?? $team ?? 'o time';

        return match ($type) {
            EventType::Goal => $related
                ? "GOOOL do {$team}! {$player} recebe de {$related} e manda para o fundo da rede."
                : "GOOOL do {$team}! ".($player ? "{$player} balança a rede." : 'Bola no fundo da rede.'),
            EventType::PenaltyGoal => "GOOOL do {$team}! ".($player ? "{$player} cobra com categoria" : 'Cobrança perfeita').' e converte o pênalti.',
            EventType::OwnGoal => ($player ? "Gol contra de {$player}." : 'Gol contra.').' Que azar para o '.($team ?? 'time').'.',
            EventType::PenaltyMissed => ($player ? "{$player} perde o pênalti!" : 'Pênalti desperdiçado!').' A torcida não acredita.',
            EventType::YellowCard => "Cartão amarelo para {$who}.",
            EventType::SecondYellow => "Segundo amarelo para {$who}. Está expulso!",
            EventType::RedCard => "Cartão vermelho direto para {$who}! Expulso.",
            EventType::Substitution => "Substituição no {$team}: entra {$player}, sai {$related}.",
            EventType::Chance => $player ? "Que chance! {$player} assusta o goleiro." : 'Que chance! Quase o gol.',
            EventType::Save => $player ? "Defesaça de {$player}!" : 'Grande defesa do goleiro!',
            EventType::Var => 'O árbitro vai ao VAR para revisar o lance.',
            EventType::Injury => $player ? "{$player} sente e recebe atendimento em campo." : 'Jogo parado para atendimento médico.',
            EventType::Whistle => 'Apita o árbitro.',
            EventType::Comment => '',
        };
    }
}
