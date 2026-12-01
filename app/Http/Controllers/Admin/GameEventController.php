<?php

namespace App\Http\Controllers\Admin;

use App\Enums\EventType;
use App\Enums\GameStatus;
use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Models\GameEvent;
use App\Models\Player;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class GameEventController extends Controller
{
    public function store(Request $request, Game $game): RedirectResponse
    {
        $data = $this->validated($request, $game);

        if ($data['minute'] === null) {
            [$data['minute'], $data['extra_minute']] = $game->currentMinute();
        }
        $data['period'] ??= $game->status->value;
        $data['text'] = filled($data['text']) ? $data['text'] : $this->defaultText($game, $data);

        $game->events()->create($data);
        $this->afterChange($game);

        return back();
    }

    public function update(Request $request, Game $game, GameEvent $event): RedirectResponse
    {
        abort_unless($event->game_id === $game->id, 404);

        $data = $this->validated($request, $game, $event);
        $data['minute'] ??= $event->minute;
        $data['period'] ??= $event->period?->value;
        $data['text'] = filled($data['text']) ? $data['text'] : $this->defaultText($game, $data);

        $event->update($data);
        $this->afterChange($game);

        return back();
    }

    public function destroy(Game $game, GameEvent $event): RedirectResponse
    {
        abort_unless($event->game_id === $game->id, 404);

        $event->delete();
        $this->afterChange($game);

        return back();
    }

    private function afterChange(Game $game): void
    {
        $game->recalculateScore();
        $game->broadcastChange();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Game $game, ?GameEvent $event = null): array
    {
        $types = array_column(EventType::options(), 'value');
        if ($event?->type === EventType::Whistle) {
            $types[] = EventType::Whistle->value;
        }

        $data = $request->validate([
            'type' => ['required', Rule::in($types)],
            'team_id' => ['nullable', 'integer', Rule::in([$game->home_team_id, $game->away_team_id])],
            'player_id' => ['nullable', 'integer', 'exists:players,id'],
            'related_player_id' => ['nullable', 'integer', 'exists:players,id', 'different:player_id'],
            'period' => ['nullable', Rule::enum(GameStatus::class)],
            'minute' => ['nullable', 'integer', 'min:0', 'max:130'],
            'extra_minute' => ['nullable', 'integer', 'min:1', 'max:30'],
            'text' => ['nullable', 'string', 'max:1000'],
        ], [
            'related_player_id.different' => 'Escolha dois jogadores diferentes.',
        ], [
            'type' => 'tipo de lance',
            'team_id' => 'time',
            'player_id' => 'jogador',
            'related_player_id' => 'segundo jogador',
            'minute' => 'minuto',
            'extra_minute' => 'acréscimo',
            'text' => 'narração',
        ]);

        $data += ['team_id' => null, 'player_id' => null, 'related_player_id' => null,
            'period' => null, 'minute' => null, 'extra_minute' => null, 'text' => null];

        $type = EventType::from($data['type']);
        $needsTeam = $type->isGoal() || in_array($type, [
            EventType::YellowCard, EventType::SecondYellow, EventType::RedCard,
            EventType::Substitution, EventType::PenaltyMissed,
        ], true);

        $errors = [];
        if ($needsTeam && ! $data['team_id']) {
            $errors['team_id'] = 'Escolha o time do lance.';
        }
        if ($type === EventType::Substitution && (! $data['player_id'] || ! $data['related_player_id'])) {
            $errors['player_id'] = 'Na substituição, informe quem entra e quem sai.';
        }
        if ($type === EventType::Comment && blank($data['text'])) {
            $errors['text'] = 'Escreva a narração do lance.';
        }

        foreach (['player_id', 'related_player_id'] as $field) {
            if ($data[$field] && (int) Player::whereKey($data[$field])->value('team_id') !== (int) $data['team_id']) {
                $errors[$field] = 'Esse jogador não é do time selecionado.';
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        if (! $data['player_id']) {
            $data['related_player_id'] = null;
        }

        return $data;
    }

    /**
     * Narration written for the narrator when they only tapped a quick button.
     *
     * @param  array<string, mixed>  $data
     */
    private function defaultText(Game $game, array $data): string
    {
        $team = $data['team_id'] ? Team::query()->find((int) $data['team_id'])?->name : null;
        $player = $data['player_id'] ? Player::query()->find((int) $data['player_id'])?->name : null;
        $related = $data['related_player_id'] ? Player::query()->find((int) $data['related_player_id'])?->name : null;
        $who = $player ?? $team ?? 'o time';

        return match (EventType::from($data['type'])) {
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
