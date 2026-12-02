<?php

namespace App\Models\Concerns;

use App\Models\Channel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For models with their own channel_id column.
 *
 * @property int|null $channel_id
 */
trait InChannel
{
    /** @return BelongsTo<Channel, $this> */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }

    public function channelId(): ?int
    {
        return $this->channel_id;
    }

    /**
     * Records of one channel; null means the main site.
     *
     * @param  Builder<static>  $query
     */
    public function scopeInChannel(Builder $query, ?int $channelId): void
    {
        $channelId === null
            ? $query->whereNull($this->qualifyColumn('channel_id'))
            : $query->where($this->qualifyColumn('channel_id'), $channelId);
    }
}
