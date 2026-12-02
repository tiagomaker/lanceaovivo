<?php

namespace App\Feeds\Providers;

use App\Enums\GameStatus;
use App\Enums\Position;
use App\Feeds\FeedException;
use App\Feeds\FeedProvider;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Sources that only publish the match as a web page: the narrator pastes the
 * link, and every sync reads the data the site embeds in that page.
 */
abstract class PageProvider implements FeedProvider
{
    abstract protected function label(): string;

    public function matches(string $league, CarbonImmutable $day): array
    {
        throw new FeedException("A busca por campeonato usa a ESPN. Do {$this->label()}, cole o link do jogo.");
    }

    public function squad(string $teamExternalId, ?string $league = null): array
    {
        return [];
    }

    /** A stable id for a match page, from its path. */
    protected function idFromUrl(string $url): string
    {
        return $this->key().'-'.substr(md5(strtolower((string) parse_url($url, PHP_URL_HOST)).parse_url($url, PHP_URL_PATH)), 0, 24);
    }

    protected function page(?string $url): string
    {
        if (! $url) {
            throw new FeedException("Falta o link do jogo no {$this->label()}.");
        }

        try {
            $response = Http::timeout((int) config('feeds.timeout', 10))
                ->withHeaders(['Accept' => 'text/html', 'Accept-Language' => 'pt-BR,pt;q=0.9'])
                ->withUserAgent('Mozilla/5.0 (compatible; LanceAoVivo/1.0)')
                ->retry(2, 500, throw: false)
                ->get($url);
        } catch (ConnectionException) {
            throw new FeedException("Não foi possível abrir a página do {$this->label()} agora.");
        }

        if (! $response->successful()) {
            throw new FeedException("O {$this->label()} respondeu com erro {$response->status()}. Confira o link.");
        }

        return $response->body();
    }

    /**
     * Seconds played in a period, as [minute, stoppage minute] the way scoreboards show it:
     * 0:00-0:59 is the 1st minute, and the 46th minute of a half is 45+1.
     *
     * @return array{0: int, 1: int|null}
     */
    protected function minuteFromSeconds(GameStatus $period, int $seconds): array
    {
        $played = intdiv(max(0, $seconds), 60) + 1;
        $base = $period->baseMinute();

        return $played > 45 ? [$base + 45, min(30, $played - 45)] : [$base + $played, null];
    }

    /**
     * Like minuteFromSeconds, but also places lances logged before kickoff,
     * at half time or after the final whistle.
     *
     * @return array{0: int, 1: int|null}
     */
    protected function minuteFor(GameStatus $period, int $seconds): array
    {
        return match ($period) {
            GameStatus::Scheduled => [0, null],
            GameStatus::HalfTime => [45, null],
            GameStatus::Finished => $seconds > 0 ? $this->minuteFromSeconds(GameStatus::SecondHalf, $seconds) : [90, null],
            default => $this->minuteFromSeconds($period, $seconds),
        };
    }

    protected function position(string $code): ?Position
    {
        $code = strtolower($code);

        return match (true) {
            $code === '' => null,
            in_array($code, ['gol', 'gk', 'g', 'goalkeeper'], true) => Position::Goalkeeper,
            in_array($code, ['zag', 'zad', 'zae', 'lad', 'lae', 'lat', 'ld', 'le', 'z'], true),
            str_contains($code, 'back'), str_contains($code, 'defender') => Position::Defender,
            in_array($code, ['vol', 'mei', 'mc', 'md', 'me', 'mec', 'mat'], true), str_contains($code, 'midfielder') => Position::Midfielder,
            in_array($code, ['ata', 'pd', 'pe', 'ca', 'sa'], true), str_contains($code, 'forward'),
            str_contains($code, 'striker'), str_contains($code, 'winger') => Position::Forward,
            default => null,
        };
    }

    protected function localKickoff(?string $date, ?string $time): ?CarbonImmutable
    {
        if (! $date) {
            return null;
        }

        $time = preg_match('/(\d{1,2})[:h](\d{2})?/', (string) $time, $m) ? sprintf('%02d:%02d', $m[1], $m[2] ?? 0) : '00:00';

        return rescue(fn () => CarbonImmutable::parse("{$date} {$time}", config('lanceaovivo.timezone'))->utc(), null, false);
    }

    protected function text(mixed $text): ?string
    {
        $text = is_string($text) ? trim(preg_replace('/\s+/u', ' ', strip_tags($text)) ?? '') : '';

        return $text === '' ? null : mb_substr($text, 0, 1000);
    }
}
