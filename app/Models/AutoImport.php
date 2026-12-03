<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A match the automatic import found on a source and tried to bring in.
 *
 * @property int $id
 * @property string $provider
 * @property string $external_id
 * @property string $league
 * @property string $home
 * @property string $away
 * @property CarbonImmutable|null $kickoff_at
 * @property string $status
 * @property int|null $game_id
 * @property int $attempts
 * @property string|null $error
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class AutoImport extends Model
{
    public const IMPORTED = 'imported';

    public const FAILED = 'failed';

    protected $fillable = [
        'provider', 'external_id', 'league', 'home', 'away', 'kickoff_at',
        'status', 'game_id', 'attempts', 'error',
    ];

    protected $attributes = [
        'attempts' => 0,
    ];

    protected function casts(): array
    {
        return [
            'kickoff_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }

    /** @return BelongsTo<Game, $this> */
    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }
}
