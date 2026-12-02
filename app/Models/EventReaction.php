<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $game_id
 * @property int $game_event_id
 * @property string $emoji
 * @property string $voter
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class EventReaction extends Model
{
    /** Reactions offered under each lance, keyed by what is stored. */
    public const EMOJIS = [
        'goal' => '⚽',
        'fire' => '🔥',
        'wow' => '😱',
        'clap' => '👏',
        'angry' => '😡',
    ];

    protected $fillable = ['game_id', 'game_event_id', 'emoji', 'voter'];
}
