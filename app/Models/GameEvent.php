<?php

namespace App\Models;

use App\Enums\EventType;
use App\Enums\GameStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $game_id
 * @property int|null $team_id
 * @property int|null $player_id
 * @property int|null $related_player_id
 * @property EventType $type
 * @property GameStatus|null $period
 * @property int $minute
 * @property int|null $extra_minute
 * @property string|null $text
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class GameEvent extends Model
{
    protected $fillable = [
        'game_id', 'team_id', 'player_id', 'related_player_id',
        'type', 'period', 'minute', 'extra_minute', 'text',
    ];

    protected function casts(): array
    {
        return [
            'type' => EventType::class,
            'period' => GameStatus::class,
            'minute' => 'integer',
            'extra_minute' => 'integer',
        ];
    }

    /** @return BelongsTo<Game, $this> */
    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    /** @return BelongsTo<Player, $this> */
    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }

    /** @return BelongsTo<Player, $this> */
    public function relatedPlayer(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'related_player_id');
    }

    /** @return array<string, mixed> */
    public function toPayload(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'team_id' => $this->team_id,
            'period' => $this->period?->value,
            'minute' => $this->minute,
            'extra_minute' => $this->extra_minute,
            'text' => $this->text,
            'player' => $this->player?->toSummary(),
            'related_player' => $this->relatedPlayer?->toSummary(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
