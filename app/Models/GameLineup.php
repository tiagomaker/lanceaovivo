<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $game_id
 * @property int $team_id
 * @property int $player_id
 * @property bool $is_starter
 * @property bool $is_captain
 * @property int $sort
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class GameLineup extends Model
{
    protected $fillable = ['game_id', 'team_id', 'player_id', 'is_starter', 'is_captain', 'sort'];

    protected function casts(): array
    {
        return [
            'is_starter' => 'boolean',
            'is_captain' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /** @return BelongsTo<Player, $this> */
    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }
}
