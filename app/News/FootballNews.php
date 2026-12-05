<?php

namespace App\News;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use SimpleXMLElement;
use Throwable;

/**
 * Football news headlines from public RSS/Atom feeds (config/news.php):
 * general football feeds plus one per Série A club. Each headline is tagged
 * with the clubs it is about. Headlines only link to the source.
 *
 * The result is kept for good and refreshed every few minutes after a
 * response has gone out, so a visitor never waits for two dozen sites.
 */
class FootballNews
{
    private const KEY = 'news:football';

    /**
     * Newest first; with a club slug, only that club's.
     *
     * @return list<array<string, mixed>>
     */
    public function items(?string $club = null): array
    {
        $items = $this->cached()['items'];

        if ($club !== null) {
            $items = array_values(array_filter($items, fn (array $i) => in_array($club, $i['clubs'], true)));
        }

        return $items;
    }

    /**
     * The clubs offered as filters, without their feed settings.
     *
     * @return list<array{slug: string, name: string, crest: string}>
     */
    public function clubs(): array
    {
        return array_map(
            fn (array $c) => ['slug' => $c['slug'], 'name' => $c['name'], 'crest' => $c['crest']],
            array_values(config('news.clubs', [])),
        );
    }

    /** @return array{items: list<array<string, mixed>>, updated_at: string|null} */
    private function cached(): array
    {
        $cached = Cache::get(self::KEY);

        if (! is_array($cached) || ! is_string($cached['updated_at'] ?? null)) {
            // First visit ever: nothing to show yet, so fetch now.
            return $this->refresh() ?? ['items' => [], 'updated_at' => null];
        }

        $age = now()->diffInSeconds(CarbonImmutable::parse($cached['updated_at']));
        if (abs($age) > (int) config('news.refresh_seconds', 600)) {
            app()->terminating(fn () => $this->refresh());
        }

        return [
            'items' => is_array($cached['items'] ?? null) ? array_values($cached['items']) : [],
            'updated_at' => $cached['updated_at'],
        ];
    }

    /** @return array{items: list<array<string, mixed>>, updated_at: string}|null */
    public function refresh(): ?array
    {
        $lock = Cache::lock(self::KEY.':refresh', 90);
        if (! $lock->get()) {
            return null;
        }

        try {
            @set_time_limit(90);
            $feeds = array_values(config('news.feeds', []));
            $clubs = array_values(config('news.clubs', []));

            $responses = Http::pool(function (Pool $pool) use ($feeds, $clubs) {
                foreach ($feeds as $i => $feed) {
                    $pool->as("feed{$i}")->timeout(8)->withHeaders($this->headers())->get($feed['url']);
                }
                foreach ($clubs as $i => $club) {
                    $pool->as("club{$i}")->timeout(8)->withHeaders($this->headers())->get($club['feed']);
                }
            });

            // The same story reaches several feeds: one per headline, with every club it was filed under.
            $items = [];
            $add = function (array $item) use (&$items) {
                $key = Str::slug(Str::limit($item['title'], 70, ''));
                if (isset($items[$key])) {
                    $items[$key]['clubs'] = array_values(array_unique([...$items[$key]['clubs'], ...$item['clubs']]));
                } else {
                    $items[$key] = $item;
                }
            };

            foreach ($feeds as $i => $feed) {
                foreach ($this->parse($responses["feed{$i}"] ?? null, $feed['name'], $clubs, timezone: $feed['timezone'] ?? null) as $item) {
                    $add($item);
                }
            }
            foreach ($clubs as $i => $club) {
                foreach ($this->parse($responses["club{$i}"] ?? null, 'ge', $clubs, $club['slug']) as $item) {
                    $add($item);
                }
            }

            // A source that failed keeps its last headlines until they get old.
            $previous = Cache::get(self::KEY);
            foreach (is_array($previous['items'] ?? null) ? $previous['items'] : [] as $item) {
                $items[Str::slug(Str::limit($item['title'], 70, ''))] ??= $item;
            }

            $result = [
                'items' => $this->recent($items),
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
     * @param  list<array<string, mixed>>  $clubs
     * @return list<array<string, mixed>>
     */
    private function parse(mixed $response, string $feedName, array $clubs, ?string $feedClub = null, ?string $timezone = null): array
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
            $source = trim((string) ($entry->source ?? '')) ?: $feedName;
            if (isset($entry->source) && Str::endsWith($title, " - {$source}")) {
                $title = Str::beforeLast($title, " - {$source}");
            }

            $date = (string) ($entry->pubDate ?? $entry->published ?? $entry->updated ?? '');
            $tagged = $this->clubsIn($title, $clubs);
            if ($feedClub !== null && ! in_array($feedClub, $tagged, true)) {
                array_unshift($tagged, $feedClub);
            }

            $items[] = [
                'title' => Str::limit($title, 180),
                'url' => $link,
                'source' => Str::limit($source, 40),
                'image' => $this->image($entry),
                'clubs' => $tagged,
                'published_at' => $this->date($date, $timezone),
            ];
        }

        return $items;
    }

    /** UTC, never later than now; with a timezone, the date's own zone is ignored. Null when unusable. */
    private function date(string $value, ?string $timezone): ?string
    {
        return rescue(function () use ($value, $timezone) {
            $date = $timezone
                ? CarbonImmutable::parse(preg_replace('/\s+([A-Z]{2,5}|[+-]\d{2}:?\d{2})$/', '', trim($value)), $timezone)
                : CarbonImmutable::parse($value);

            // A few minutes ahead is clock skew; more is a wrong date, and
            // the headline waits until then (ESPN dates some items an hour ahead).
            if ($date->greaterThan(now()->addMinutes(10))) {
                return null;
            }

            return $date->min(now())->utc()->toIso8601String();
        }, null, false);
    }

    /**
     * Slugs of the clubs a headline names.
     *
     * @param  list<array<string, mixed>>  $clubs
     * @return list<string>
     */
    private function clubsIn(string $title, array $clubs): array
    {
        $text = Str::lower(Str::ascii($title));
        $found = [];

        foreach ($clubs as $club) {
            $terms = array_map(fn (string $t) => preg_quote(Str::lower(Str::ascii($t)), '/'), $club['terms'] ?? []);
            if ($terms && preg_match('/(?<![\w-])('.implode('|', $terms).')(?![\w-])/u', $text)) {
                $found[] = $club['slug'];
            }
        }

        return $found;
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
     * Newest first, without undated or old items.
     *
     * @param  array<array-key, array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function recent(array $items): array
    {
        $since = now()->subDays((int) config('news.max_age_days', 7));
        $items = array_filter($items, fn (array $i) => $i['published_at'] && CarbonImmutable::parse($i['published_at'])->greaterThan($since));
        usort($items, fn (array $a, array $b) => strcmp((string) $b['published_at'], (string) $a['published_at']));

        return array_slice($items, 0, (int) config('news.keep', 600));
    }
}
