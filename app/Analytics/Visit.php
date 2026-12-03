<?php

namespace App\Analytics;

use App\Models\Channel;
use App\Models\Game;
use App\Support\Hosted;
use Illuminate\Http\Request;

/**
 * A request to a public page, as the analytics see it: which page, who
 * (an anonymous visitor hash), and whether it was a page opened or just the
 * page refreshing its live data in the background.
 */
final readonly class Visit
{
    /** Public pages counted, by route name. */
    public const ROUTES = [
        'home', 'grenal', 'games.show', 'channels.show', 'channels.games.show', 'hosted.home', 'hosted.register',
    ];

    private const BOTS = '/bot|crawl|spider|slurp|preview|facebookexternalhit|whatsapp|telegram|discord|slack|embedly|curl|wget|python|httpclient|java\/|go-http|headless|lighthouse|pingdom|uptime|monitor|scan/i';

    public function __construct(
        public string $visitor,
        public string $page,
        public ?int $gameId,
        public ?int $channelId,
        public bool $opened,
        public string $source,
        public string $device,
    ) {}

    /** Whether this request should be counted at all (before running it). */
    public static function counts(Request $request): bool
    {
        if (! $request->isMethod('GET') || $request->user() !== null) {
            return false;
        }

        $agent = (string) $request->userAgent();

        return $agent !== ''
            && ! preg_match(self::BOTS, $agent)
            && in_array($request->route()?->getName(), self::ROUTES, true);
    }

    public static function from(Request $request, string $visitor): self
    {
        $route = $request->route();
        $game = $route?->parameter('game');
        $channel = $route?->parameter('channel');
        $gameId = $game instanceof Game ? $game->id : (is_numeric($game) ? (int) $game : null);
        $channelId = $channel instanceof Channel ? $channel->id : ($game instanceof Game ? $game->channel_id : null);

        $page = match (true) {
            $gameId !== null => "game:{$gameId}",
            $channelId !== null => "channel:{$channelId}",
            default => (string) $route?->getName(),
        };

        return new self(
            visitor: $visitor,
            page: $page,
            gameId: $gameId,
            channelId: $channelId,
            // Live pages refresh their data with partial reloads; those only say "still here".
            opened: ! $request->hasHeader('X-Inertia-Partial-Component'),
            source: self::source($request),
            device: preg_match('/Mobi|Android|iPhone|iPad/i', (string) $request->userAgent()) ? 'mobile' : 'desktop',
        );
    }

    /** Where the visitor came from: a campaign tag, a known site, or straight in. */
    private static function source(Request $request): string
    {
        $tag = strtolower(trim((string) $request->query('utm_source')));
        if ($tag !== '' && preg_match('/^[a-z0-9._-]{1,40}$/', $tag)) {
            return $tag;
        }

        $host = strtolower((string) parse_url((string) $request->headers->get('referer'), PHP_URL_HOST));
        $host = (string) preg_replace('/^(www|m|l|lm|mobile)\./', '', $host);
        $own = [(string) parse_url((string) config('app.url'), PHP_URL_HOST), Hosted::domain()];

        return match (true) {
            $host === '' => 'direct',
            in_array($host, $own, true) => 'site',
            (bool) preg_match('/(^|\.)(whatsapp\.com|wa\.me)$/', $host) => 'whatsapp',
            (bool) preg_match('/(^|\.)google\./', $host) => 'google',
            (bool) preg_match('/(^|\.)(facebook\.com|fb\.com|fb\.me)$/', $host) => 'facebook',
            (bool) preg_match('/(^|\.)instagram\.com$/', $host) => 'instagram',
            (bool) preg_match('/(^|\.)(t\.co|twitter\.com|x\.com)$/', $host) => 'x',
            (bool) preg_match('/(^|\.)(linkedin\.com|lnkd\.in)$/', $host) => 'linkedin',
            (bool) preg_match('/(^|\.)(bing\.com|duckduckgo\.com|yahoo\.com)$/', $host) => 'busca',
            default => mb_substr($host, 0, 40),
        };
    }
}
