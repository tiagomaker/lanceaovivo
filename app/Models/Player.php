<?php

namespace App\Models;

use App\Enums\Position;
use App\Models\Concerns\BelongsToChannel;
use Carbon\CarbonImmutable;
use Database\Factories\PlayerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $team_id
 * @property string $name
 * @property int $number
 * @property Position $position
 * @property string|null $external_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Player extends Model implements BelongsToChannel
{
    /** @use HasFactory<PlayerFactory> */
    use HasFactory;

    protected $fillable = ['team_id', 'name', 'number', 'position'];

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'position' => Position::class,
        ];
    }

    public function channelId(): ?int
    {
        return $this->team->channel_id;
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return array<string, mixed> */
    public function toSummary(): array
    {
        return [
            'id' => $this->id,
            'team_id' => $this->team_id,
            'name' => $this->name,
            'number' => $this->number,
            'position' => $this->position->value,
        ];
    }
}
