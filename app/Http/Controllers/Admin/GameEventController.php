<?php

namespace App\Http\Controllers\Admin;

use App\Enums\EventType;
use App\Enums\GameStatus;
use App\Http\Controllers\Controller;
use App\Jobs\SendGoalNotification;
use App\Models\Game;
use App\Models\GameEvent;
use App\Models\Player;
use App\Models\Team;
use App\Support\EventNarration;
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
            $data['period'] ??= $game->status->value;
        }
        $data['period'] ??= $this->periodOf($game, (int) $data['minute'])->value;
        $data['text'] = filled($data['text']) ? $data['text'] : $this->defaultText($game, $data);

        $event = $game->events()->create($data);
        $this->afterChange($game, $event->type->isGoal());

        if ($event->type->isGoal() && $game->status->isLive()) {
            SendGoalNotification::dispatch($event->id);
        }

        return back();
    }

    public function update(Request $request, Game $game, GameEvent $event): RedirectResponse
    {
        abort_unless($event->game_id === $game->id, 404);

        $data = $this->validated($request, $game, $event);
        $data['minute'] ??= $event->minute;
        // A corrected minute, or stoppage time typed in afterwards, may move the lance to the other half.
        $corrected = (int) $data['minute'] !== $event->minute
            || ($data['extra_minute'] !== null && (int) $data['extra_minute'] !== (int) $event->extra_minute);
        // With the match set back to "Pré-jogo" there is no half to move it to: it keeps its own.
        $data['period'] ??= $corrected && $game->status !== GameStatus::Scheduled
            ? $this->periodOf($game, (int) $data['minute'])->value
            : $event->period?->value;
        $data['text'] = filled($data['text']) ? $data['text'] : $this->defaultText($game, $data);
        $wasGoal = $event->type->isGoal();

        // An imported lance the narrator corrected stays corrected: the feed stops overwriting it.
        $event->update([...$data, 'locked' => $event->source !== null]);
        $this->afterChange($game, $wasGoal || $event->type->isGoal());

        return back();
    }

    public function destroy(Game $game, GameEvent $event): RedirectResponse
    {
        abort_unless($event->game_id === $game->id, 404);

        // Remember deleted imported lances, so the next sync doesn't bring them back.
        if ($event->source && $event->external_id) {
            $game->feed?->dismiss($event->external_id);
        }

        $event->delete();
        $this->afterChange($game, $event->type->isGoal());

        return back();
    }

    /**
     * Only a goal moves the score. Any other lance leaves it as it is, so a
     * score kept by an online source survives what the narrator types.
     */
    private function afterChange(Game $game, bool $goal): void
    {
        if ($goal) {
            $game->recalculateScore();
        }

        $game->broadcastChange();
    }

    /**
     * The half a typed minute belongs to. A lance logged at the interval or
     * after the final whistle still happened during play.
     */
    private function periodOf(Game $game, int $minute): GameStatus
    {
        return match ($game->status) {
            GameStatus::Scheduled, GameStatus::FirstHalf => $game->status,
            GameStatus::HalfTime => GameStatus::FirstHalf,
            GameStatus::SecondHalf, GameStatus::Finished => $minute > 45 ? GameStatus::SecondHalf : GameStatus::FirstHalf,
        };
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
            'player_id' => ['nullable', 'integer', Rule::exists('players', 'id')->whereIn('team_id', [$game->home_team_id, $game->away_team_id])],
            'related_player_id' => ['nullable', 'integer', Rule::exists('players', 'id')->whereIn('team_id', [$game->home_team_id, $game->away_team_id]), 'different:player_id'],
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
        return EventNarration::make(
            EventType::from($data['type']),
            $data['team_id'] ? Team::query()->find((int) $data['team_id'])?->name : null,
            $data['player_id'] ? Player::query()->find((int) $data['player_id'])?->name : null,
            $data['related_player_id'] ? Player::query()->find((int) $data['related_player_id'])?->name : null,
        );
    }
}
