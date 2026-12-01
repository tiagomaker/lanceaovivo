<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
