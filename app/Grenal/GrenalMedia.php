<?php

namespace App\Grenal;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use SimpleXMLElement;
use Throwable;

/**
 * News headlines and YouTube videos about the two clubs, read from public
 * RSS/Atom feeds. Headlines only link to the source; nothing is copied.
 *
 * The result is kept for good and refreshed every few minutes after a
 * response has gone out, so a visitor never waits for a dozen sites.
 */
class GrenalMedia
{
    private const KEY = 'grenal:media';

    /** @return array{news: array<int, mixed>, videos: array<int, mixed>, updated_at: string|null} */
    public function get(): array
    {
        $cached = Cache::get(self::KEY);

        if (! is_array($cached) || ! is_string($cached['updated_at'] ?? null)) {
            // First visit ever: nothing to show yet, so fetch now.
            return $this->refresh() ?? ['news' => [], 'videos' => [], 'updated_at' => null];
        }

        $age = now()->diffInSeconds(CarbonImmutable::parse($cached['updated_at']));
        if (abs($age) > (int) config('grenal.refresh_seconds', 600)) {
            app()->terminating(fn () => $this->refresh());
        }

        return [
            'news' => is_array($cached['news'] ?? null) ? array_values($cached['news']) : [],
            'videos' => is_array($cached['videos'] ?? null) ? array_values($cached['videos']) : [],
            'updated_at' => $cached['updated_at'],
        ];
    }

    /** @return array{news: array<int, array<string, mixed>>, videos: array<int, array<string, mixed>>, updated_at: string}|null */
    public function refresh(): ?array
    {
        $lock = Cache::lock(self::KEY.':refresh', 90);
        if (! $lock->get()) {
            return null;
        }

        try {
            @set_time_limit(90);
            $news = config('grenal.news', []);
            $channels = config('grenal.youtube', []);

            $responses = Http::pool(function (Pool $pool) use ($news, $channels) {
                foreach ($news as $i => $feed) {
                    $pool->as("news{$i}")->timeout(8)->withHeaders($this->headers())->get($feed['url']);
                }
                foreach ($channels as $i => $channel) {
                    $pool->as("yt{$i}")->timeout(8)->withHeaders($this->headers())
                        ->get('https://www.youtube.com/feeds/videos.xml', ['channel_id' => $channel['id']]);
                }
            });

            // The same story reaches several feeds (ge, and Google News pointing at ge): one per headline.
            $items = [];
            foreach ($news as $i => $feed) {
                foreach ($this->parseNews($responses["news{$i}"] ?? null, $feed) as $item) {
                    $items[Str::slug(Str::limit($item['title'], 70, ''))] ??= $item;
                }
            }

            // A few per channel, so one busy channel doesn't fill the list.
            $videos = [];
            foreach ($channels as $i => $channel) {
                $recent = $this->recent($this->parseVideos($responses["yt{$i}"] ?? null, $channel), 'published_at', (int) config('grenal.videos_per_channel', 4));
                foreach ($recent as $video) {
                    $videos[$video['id']] ??= $video;
                }
            }

            $previous = Cache::get(self::KEY);
            $result = [
                // One source failing keeps its last good items.
                'news' => $this->recent($items ?: ($previous['news'] ?? []), 'published_at', 80),
                'videos' => $this->recent($videos ?: ($previous['videos'] ?? []), 'published_at', 40),
                'updated_at' => now()->toIso8601String(),
            ];

            Cache::forever(self::KEY, $result);

            return $result;
        } catch (Throwable $e) {
            report($e);

            return null;
        } finally {
            $lock->release();
        }
    }

    /** @return array<string, string> */
    private function headers(): array
    {
        return [
            'User-Agent' => 'Mozilla/5.0 (compatible; LanceAoVivo/1.0; +'.config('app.url').')',
            'Accept' => 'application/rss+xml, application/atom+xml, application/xml;q=0.9, */*;q=0.8',
        ];
    }

    /**
     * @param  array{name: string, url: string, club: string}  $feed
     * @return array<int, array<string, mixed>>
     */
    private function parseNews(mixed $response, array $feed): array
    {
        $xml = $this->xml($response);
        if (! $xml) {
            return [];
        }

        $entries = isset($xml->channel) ? $xml->channel->item : $xml->entry;
        $items = [];

        foreach ($entries as $entry) {
            $title = $this->text((string) $entry->title);
            $link = (string) ($entry->link['href'] ?? '') ?: trim((string) $entry->link);
            if ($title === '' || ! Str::startsWith($link, ['http://', 'https://'])) {
                continue;
            }

            // Google News appends " - Source" to the title and names the outlet apart.
            $source = trim((string) ($entry->source ?? '')) ?: $feed['name'];
            if (isset($entry->source) && Str::endsWith($title, " - {$source}")) {
                $title = Str::beforeLast($title, " - {$source}");
            }

            // General feeds (all of RS sport, national outlets) only bring what names a club.
            if ($feed['club'] === 'neutral' && $this->club($title, 'neutral') === 'neutral') {
                continue;
            }

            $date = (string) ($entry->pubDate ?? $entry->published ?? $entry->updated ?? '');

            $items[] = [
                'title' => Str::limit($title, 180),
                'url' => $link,
                'source' => Str::limit($source, 40),
                'club' => $this->club($title, $feed['club']),
                'image' => $this->image($entry),
                'published_at' => rescue(fn () => CarbonImmutable::parse($date)->toIso8601String(), null, false),
            ];
        }

        return $items;
    }

    /**
     * @param  array{name: string, id: string, club: string}  $channel
     * @return array<int, array<string, mixed>>
     */
    private function parseVideos(mixed $response, array $channel): array
    {
        $xml = $this->xml($response);
        if (! $xml) {
            return [];
        }

        $videos = [];
        foreach ($xml->entry as $entry) {
            $yt = $entry->children('http://www.youtube.com/xml/schemas/2015');
            $id = (string) $yt->videoId;
            if (! preg_match('/^[A-Za-z0-9_-]{6,20}$/', $id)) {
                continue;
            }

            $title = $this->text((string) $entry->title);
            if ($channel['club'] === 'neutral' && $this->club($title, 'neutral') === 'neutral') {
                continue;
            }

            $videos[] = [
                'id' => $id,
                'title' => Str::limit($title, 140),
                'channel' => $channel['name'],
                'club' => $this->club($title, $channel['club']),
                'published_at' => rescue(fn () => CarbonImmutable::parse((string) $entry->published)->toIso8601String(), null, false),
                'shorts' => Str::contains(Str::lower($title), '#shorts'),
            ];
        }

        return $videos;
    }

    private function xml(mixed $response): ?SimpleXMLElement
    {
        if (! $response instanceof Response || ! $response->successful()) {
            return null;
        }

        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($response->body(), SimpleXMLElement::class, LIBXML_NOCDATA | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $xml ?: null;
    }

    private function image(SimpleXMLElement $entry): ?string
    {
        $media = $entry->children('http://search.yahoo.com/mrss/');
        // Attributes of namespaced elements are only reachable through attributes().
        $attribute = fn (SimpleXMLElement $element) => (string) ($element->attributes()['url'] ?? '');
        $url = $attribute($media->content) ?: $attribute($media->thumbnail);

        if ($url === '' && isset($entry->enclosure) && Str::startsWith((string) $entry->enclosure['type'], 'image/')) {
            $url = (string) $entry->enclosure['url'];
        }

        return Str::startsWith($url, 'https://') ? $url : null;
    }

    private function text(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
    }

    /**
     * Which club a headline is about, by its words; a club's own feed is
     * about that club. "neutral" means it names neither.
     */
    private function club(string $title, string $fallback): string
    {
        $text = Str::lower(Str::ascii($title));
        $gremio = (bool) preg_match('/\b(gremio|gremista|tricolor|imortal)\b/', $text);
        $inter = (bool) preg_match('/\b(inter|internacional|colorado|colorada|colorados|beira-rio)\b/', $text);

        return match (true) {
            $gremio && $inter, (bool) preg_match('/\b(gre-?nal|dupla)\b/', $text) => 'both',
            $gremio => 'gremio',
            $inter => 'inter',
            default => $fallback === 'neutral' ? 'neutral' : $fallback,
        };
    }

    /**
     * Newest first, without undated or old items.
     *
     * @param  array<array-key, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function recent(array $items, string $field, int $limit): array
    {
        $since = now()->subDays((int) config('grenal.max_age_days', 5));
        $items = array_filter($items, fn (array $i) => $i[$field] && CarbonImmutable::parse($i[$field])->greaterThan($since));
        usort($items, fn (array $a, array $b) => strcmp((string) $b[$field], (string) $a[$field]));

        return array_slice($items, 0, $limit);
    }
}
