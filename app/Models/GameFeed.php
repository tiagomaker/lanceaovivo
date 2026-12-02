<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An online source that keeps a match up to date on its own.
 *
 * @property int $id
 * @property int $game_id
 * @property string $provider
 * @property string $external_id
 * @property string|null $league
 * @property string|null $source_url
 * @property bool $enabled
 * @property int $interval_seconds
 * @property array<string, bool>|null $options
 * @property list<string>|null $dismissed
 * @property string|null $lineup_hash
 * @property CarbonImmutable|null $last_synced_at
 * @property CarbonImmutable|null $next_sync_at
 * @property string|null $last_error
 * @property int $failures
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class GameFeed extends Model
{
    /** What a sync is allowed to touch. All on by default; the narrator can switch any of them off. */
    public const OPTIONS = [
        'score' => 'Placar, período e relógio',
        'events' => 'Lances principais (gols, cartões, trocas, VAR)',
        'narration' => 'Narração lance a lance',
        'lineups' => 'Escalações',
        'stats' => 'Estatísticas',
        'details' => 'Estádio e árbitro',
    ];

    public const INTERVALS = [60, 120, 300];

    protected $fillable = [
        'game_id', 'provider', 'external_id', 'league', 'source_url', 'enabled',
        'interval_seconds', 'options', 'dismissed', 'lineup_hash', 'last_synced_at',
        'next_sync_at', 'last_error', 'failures',
    ];

    protected $attributes = [
        'enabled' => true,
        'interval_seconds' => 60,
        'failures' => 0,
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'interval_seconds' => 'integer',
            'options' => 'array',
            'dismissed' => 'array',
            'last_synced_at' => 'datetime',
            'next_sync_at' => 'datetime',
            'failures' => 'integer',
        ];
    }

    /** @return BelongsTo<Game, $this> */
    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function wants(string $option): bool
    {
        return (bool) ($this->options[$option] ?? true);
    }

    /** @return array<string, bool> */
    public function optionsWithDefaults(): array
    {
        $options = [];
        foreach (array_keys(self::OPTIONS) as $key) {
            $options[$key] = $this->wants($key);
        }

        return $options;
    }

    public function dismiss(string $externalId): void
    {
        $this->dismissed = array_values(array_unique([...($this->dismissed ?? []), $externalId]));
        $this->save();
    }

    public function isDismissed(string $externalId): bool
    {
        return in_array($externalId, $this->dismissed ?? [], true);
    }

    /** @return array<string, mixed> */
    public function toPanel(): array
    {
        return [
            'id' => $this->id,
            'provider' => $this->provider,
            'provider_label' => config("feeds.providers.{$this->provider}.label", $this->provider),
            'source_url' => $this->source_url,
            'enabled' => $this->enabled,
            'interval_seconds' => $this->interval_seconds,
            'options' => $this->optionsWithDefaults(),
            'last_synced_at' => $this->last_synced_at?->toIso8601String(),
            'next_sync_at' => $this->next_sync_at?->toIso8601String(),
            'last_error' => $this->last_error,
            'dismissed_count' => count($this->dismissed ?? []),
        ];
    }
}
