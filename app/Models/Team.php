<?php

namespace App\Models;

use App\Enums\CrestShape;
use App\Models\Concerns\BelongsToChannel;
use App\Models\Concerns\InChannel;
use Carbon\CarbonImmutable;
use Database\Factories\TeamFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property int|null $channel_id
 * @property-read Channel|null $channel
 * @property string $name
 * @property string $short_name
 * @property string|null $city
 * @property string|null $coach
 * @property string $primary_color
 * @property string $secondary_color
 * @property CrestShape $crest_shape
 * @property string|null $crest_path
 * @property string|null $crest_link
 * @property string|null $external_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Team extends Model implements BelongsToChannel
{
    /** @use HasFactory<TeamFactory> */
    use HasFactory, InChannel;

    protected $fillable = [
        'name', 'short_name', 'city', 'coach', 'primary_color', 'secondary_color',
        'crest_shape', 'crest_path', 'crest_link',
    ];

    protected $attributes = [
        'crest_shape' => 'classic',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['crest_shape' => CrestShape::class];
    }

    protected static function booted(): void
    {
        static::deleted(fn (Team $team) => $team->deleteUploadedCrest());
    }

    /** @return HasMany<Player, $this> */
    public function players(): HasMany
    {
        return $this->hasMany(Player::class)->orderBy('number');
    }

    /** Where the official crest image is served from, if the team has one. */
    public function crestUrl(): ?string
    {
        if ($this->crest_path) {
            // Root-relative, so it works on whatever host the app is opened from.
            return '/storage/'.$this->crest_path;
        }

        return $this->crest_link;
    }

    public function deleteUploadedCrest(): void
    {
        if ($this->crest_path) {
            Storage::disk('public')->delete($this->crest_path);
        }
    }

    /** @return array<string, mixed> */
    public function toSummary(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'short_name' => $this->short_name,
            'city' => $this->city,
            'coach' => $this->coach,
            'primary_color' => $this->primary_color,
            'secondary_color' => $this->secondary_color,
            'crest_shape' => $this->crest_shape->value,
            'crest_url' => $this->crestUrl(),
        ];
    }
}
