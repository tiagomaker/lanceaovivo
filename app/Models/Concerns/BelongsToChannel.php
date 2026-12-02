<?php

namespace App\Models\Concerns;

/**
 * A record that lives inside one channel, or in the main site (null).
 * Panel routes refuse records from any other channel than the user's.
 */
interface BelongsToChannel
{
    public function channelId(): ?int;
}
