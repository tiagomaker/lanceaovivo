<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $game_id
 * @property string $kind
 * @property string $choice
 * @property string $voter
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class GameVote extends Model
{
    public const WINNER = 'winner';

    public const MVP = 'mvp';

    protected $fillable = ['game_id', 'kind', 'choice', 'voter'];
}
