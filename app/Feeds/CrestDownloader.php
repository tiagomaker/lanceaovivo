<?php

namespace App\Feeds;

use App\Models\Team;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Copies the crest of an imported team into storage, once, as if the
 * narrator had uploaded it. The link preview image only draws uploaded
 * crests (it never fetches URLs on request), so this is what puts the real
 * crest in shared links.
 *
 * Only images from the sources' own CDNs are fetched, never arbitrary links.
 */
class CrestDownloader
{
    /** Image hosts of the feed sources; subdomains included. */
    public const HOSTS = ['espncdn.com', 'globo.com', 'glbimg.com', 'imguol.com', 'uol.com.br'];

    private const TYPES = [
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_WEBP => 'webp',
        IMAGETYPE_GIF => 'gif',
    ];

    private const MAX_BYTES = 2 * 1024 * 1024;

    public static function allowed(?string $url): bool
    {
        if (! $url || ! str_starts_with($url, 'https://')) {
            return false;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        foreach (self::HOSTS as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.'.$allowed)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Gives a team that only has a source crest link its own stored copy.
     * Teams with an uploaded crest, or a link to anywhere else, are left alone.
     */
    public function adopt(Team $team): bool
    {
        if ($team->crest_path || ! self::allowed($team->crest_link)) {
            return false;
        }

        $path = $this->store((string) $team->crest_link);
        if (! $path) {
            return false;
        }

        $team->crest_path = $path;
        $team->crest_link = null;
        $team->save();

        return true;
    }

    /** Downloads one crest image; null when it isn't a small raster image. */
    public function store(string $url): ?string
    {
        if (! self::allowed($url)) {
            return null;
        }

        try {
            $response = Http::timeout((int) config('feeds.timeout', 10))
                ->withOptions(['allow_redirects' => false])
                ->get($url);
        } catch (Throwable) {
            return null;
        }

        $body = $response->body();
        if (! $response->successful() || $body === '' || strlen($body) > self::MAX_BYTES) {
            return null;
        }

        $info = @getimagesizefromstring($body);
        $extension = $info ? (self::TYPES[$info[2]] ?? null) : null;
        if (! $extension) {
            return null;
        }

        $path = 'crests/'.Str::random(40).'.'.$extension;

        return Storage::disk('public')->put($path, $body) ? $path : null;
    }
}
