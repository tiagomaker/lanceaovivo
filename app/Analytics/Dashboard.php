<?php

namespace App\Analytics;

use App\Models\Channel;
use App\Models\Game;
use App\Models\GameVote;
use App\Models\Player;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The site master's analytics page: audience, what is being watched, polls
 * and fan activity. Built at most once a minute and shared (plain arrays only,
 * like everything in the cache).
 */
class Dashboard
{
    public const CACHE_SECONDS = 60;

    private const CACHE_KEY = 'analytics:dashboard';

    private const SOURCES = [
        'direct' => 'Direto (link digitado, app ou WhatsApp)',
        'site' => 'Navegando no próprio site',
        'whatsapp' => 'WhatsApp Web',
        'google' => 'Google',
        'busca' => 'Outras buscas',
        'facebook' => 'Facebook',
        'instagram' => 'Instagram',
        'x' => 'X (Twitter)',
        'linkedin' => 'LinkedIn',
    ];

    private CarbonImmutable $now;

    private CarbonImmutable $todayStart;

    /** @var array<string, array{label: string, url: string|null, kind: string}> */
    private array $pageInfo = [];

    /** @return array<string, mixed> */
    public static function cached(): array
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, fn () => (new self)->build());
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array<string, mixed> */
    public function build(): array
    {
        $timezone = (string) config('lanceaovivo.timezone');
        $this->now = CarbonImmutable::now('UTC');
        $this->todayStart = $this->now->setTimezone($timezone)->startOfDay()->utc();

        $onlinePages = $this->onlinePages();
        $games = $this->games($onlinePages);
        $this->describePages(array_merge(
            array_column($onlinePages, 'page'),
            $this->topPageKeys(),
        ));

        return [
            'generated_at' => $this->now->toIso8601ZuluString(),
            'online_minutes' => Recorder::ONLINE_MINUTES,
            'online' => [
                'now' => array_sum(array_column($onlinePages, 'online')),
                ...$this->peakToday(),
                'pages' => array_map(fn (array $row) => [...$this->page($row['page']), 'online' => $row['online']], $onlinePages),
            ],
            'totals' => $this->totals(),
            'hourly' => $this->hourly(),
            'daily' => $this->daily($timezone),
            'pages_today' => $this->topPages($this->todayStart),
            'pages_all' => $this->topPages(null),
            'games' => $games,
            'sources' => $this->sources(),
            'devices' => $this->devices(),
            'channels' => $this->channels($onlinePages),
        ];
    }

    private function utc(CarbonImmutable $time): string
    {
        return $time->utc()->format('Y-m-d H:i:s');
    }

    /** @return array<int, array{page: string, game_id: int|null, channel_id: int|null, online: int}> */
    private function onlinePages(): array
    {
        return DB::table('analytics_presence')
            ->where('last_seen_at', '>=', $this->utc($this->now->subMinutes(Recorder::ONLINE_MINUTES)))
            ->groupBy('page')
            ->selectRaw('page, max(game_id) as game_id, max(channel_id) as channel_id, count(*) as online')
            ->orderByDesc('online')
            ->get()
            ->map(fn (object $row) => [
                'page' => (string) $row->page,
                'game_id' => $row->game_id !== null ? (int) $row->game_id : null,
                'channel_id' => $row->channel_id !== null ? (int) $row->channel_id : null,
                'online' => (int) $row->online,
            ])
            ->values()
            ->all();
    }

    /** @return array{peak_today: int, peak_today_at: string|null} */
    private function peakToday(): array
    {
        $peak = DB::table('analytics_online')
            ->where('minute', '>=', $this->utc($this->todayStart))
            ->orderByDesc('online')
            ->orderBy('minute')
            ->first();

        return [
            'peak_today' => (int) ($peak->online ?? 0),
            'peak_today_at' => $peak ? CarbonImmutable::parse((string) $peak->minute, 'UTC')->toIso8601ZuluString() : null,
        ];
    }

    /** @return array<string, int> */
    private function totals(): array
    {
        $today = $this->utc($this->todayStart);
        $views = fn (?string $from) => (int) DB::table('analytics_hourly')->when($from, fn ($q) => $q->where('hour', '>=', $from))->sum('views');
        $votes = fn (string $kind, ?string $from) => DB::table('game_votes')->where('kind', $kind)->when($from, fn ($q) => $q->where('created_at', '>=', $from))->count();
        $todayLocal = $this->todayStart->setTimezone((string) config('lanceaovivo.timezone'));

        return [
            'views_today' => $views($today),
            'views_7d' => $views($this->utc($this->todayStart->subDays(6))),
            'views_total' => $views(null),
            'visitors_today' => DB::table('analytics_visitors')->where('day', $todayLocal->format('Y-m-d'))->count(),
            'visitors_30d' => DB::table('analytics_visitors')->where('day', '>=', $todayLocal->subDays(29)->format('Y-m-d'))->distinct()->count('visitor'),
            'winner_votes_total' => $votes(GameVote::WINNER, null),
            'winner_votes_today' => $votes(GameVote::WINNER, $today),
            'mvp_votes_total' => $votes(GameVote::MVP, null),
            'mvp_votes_today' => $votes(GameVote::MVP, $today),
            'reactions_total' => DB::table('event_reactions')->count(),
            'reactions_today' => DB::table('event_reactions')->where('created_at', '>=', $today)->count(),
            'goal_alerts' => DB::table('push_subscriptions')->count(),
        ];
    }

    /**
     * Page views per hour, the last 24 hours, and the most people online in each.
     *
     * @return array<int, array{hour: string, views: int, online: int}>
     */
    private function hourly(): array
    {
        $first = $this->now->startOfHour()->subHours(23);
        $views = DB::table('analytics_hourly')
            ->where('hour', '>=', $this->utc($first))
            ->groupBy('hour')
            ->selectRaw('hour, sum(views) as views')
            ->pluck('views', 'hour');
        $online = DB::table('analytics_online')
            ->where('minute', '>=', $this->utc($first))
            ->get(['minute', 'online'])
            ->groupBy(fn (object $row) => substr((string) $row->minute, 0, 13))
            ->map(fn (Collection $rows) => (int) $rows->max('online'));

        $series = [];
        for ($hour = $first; $hour <= $this->now; $hour = $hour->addHour()) {
            $key = $this->utc($hour);
            $series[] = [
                'hour' => $hour->toIso8601ZuluString(),
                'views' => (int) ($views[$key] ?? 0),
                'online' => (int) ($online[substr($key, 0, 13)] ?? 0),
            ];
        }

        return $series;
    }

    /**
     * Visitors and page views per day (São Paulo time), the last 30 days.
     *
     * @return array<int, array{day: string, visitors: int, views: int}>
     */
    private function daily(string $timezone): array
    {
        $today = $this->now->setTimezone($timezone)->startOfDay();
        $first = $today->subDays(29);

        $visitors = DB::table('analytics_visitors')
            ->where('day', '>=', $first->format('Y-m-d'))
            ->groupBy('day')
            ->selectRaw('day, count(*) as visitors')
            ->pluck('visitors', 'day');

        $views = [];
        DB::table('analytics_hourly')
            ->where('hour', '>=', $this->utc($first))
            ->groupBy('hour')
            ->selectRaw('hour, sum(views) as views')
            ->get()
            ->each(function (object $row) use (&$views, $timezone) {
                $day = CarbonImmutable::parse((string) $row->hour, 'UTC')->setTimezone($timezone)->format('Y-m-d');
                $views[$day] = ($views[$day] ?? 0) + (int) $row->views;
            });

        $series = [];
        for ($day = $first; $day <= $today; $day = $day->addDay()) {
            $key = $day->format('Y-m-d');
            $series[] = ['day' => $key, 'visitors' => (int) ($visitors[$key] ?? 0), 'views' => $views[$key] ?? 0];
        }

        return $series;
    }

    /** @return array<int, string> */
    private function topPageKeys(): array
    {
        return DB::table('analytics_hourly')
            ->groupBy('page')
            ->selectRaw('page, sum(views) as views')
            ->orderByDesc('views')
            ->limit(15)
            ->pluck('page')
            ->map(fn ($page) => (string) $page)
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function topPages(?CarbonImmutable $from): array
    {
        $rows = DB::table('analytics_hourly')
            ->when($from, fn ($q) => $q->where('hour', '>=', $this->utc($from)))
            ->groupBy('page')
            ->selectRaw('page, sum(views) as views')
            ->orderByDesc('views')
            ->limit(15)
            ->get();
        $pages = $rows->pluck('page')->map(fn ($page) => (string) $page)->all();
        $this->describePages($pages);

        $visitors = DB::table('analytics_page_visitors')
            ->whereIn('page', $pages)
            ->when($from, fn ($q) => $q->where('day', '>=', $from->setTimezone((string) config('lanceaovivo.timezone'))->format('Y-m-d')))
            ->groupBy('page')
            ->selectRaw('page, count(*) as visitors')
            ->pluck('visitors', 'page');

        return $rows->map(fn (object $row) => [
            ...$this->page((string) $row->page),
            'views' => (int) $row->views,
            'visitors' => (int) ($visitors[$row->page] ?? 0),
        ])->values()->all();
    }

    /**
     * Matches with an audience or fan activity: views, people, polls, the man
     * of the match, reactions and goal alerts.
     *
     * @param  array<int, array{page: string, game_id: int|null, channel_id: int|null, online: int}>  $onlinePages
     * @return array<int, array<string, mixed>>
     */
    private function games(array $onlinePages): array
    {
        $views = DB::table('analytics_hourly')->whereNotNull('game_id')->groupBy('game_id')
            ->selectRaw('game_id, sum(views) as views')->pluck('views', 'game_id');
        $votes = DB::table('game_votes')->groupBy('game_id', 'kind', 'choice')
            ->selectRaw('game_id, kind, choice, count(*) as votes')->get();
        $reactions = DB::table('event_reactions')->groupBy('game_id')
            ->selectRaw('game_id, count(*) as reactions')->pluck('reactions', 'game_id');
        $alerts = DB::table('game_push_subscription')->groupBy('game_id')
            ->selectRaw('game_id, count(*) as alerts')->pluck('alerts', 'game_id');
        $online = collect($onlinePages)->whereNotNull('game_id')->pluck('online', 'game_id');

        $ids = collect([...$views->keys(), ...$votes->pluck('game_id'), ...$reactions->keys(), ...$alerts->keys(), ...$online->keys()])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->sortByDesc(fn (int $id) => ((int) ($online[$id] ?? 0)) * 1000 + (int) ($views[$id] ?? 0))
            ->take(40)
            ->values();

        $models = Game::query()->with('homeTeam', 'awayTeam', 'channel')->whereIn('id', $ids)->get()->keyBy('id');
        $visitors = DB::table('analytics_page_visitors')
            ->whereIn('page', $ids->map(fn (int $id) => "game:{$id}"))
            ->groupBy('page')->selectRaw('page, count(*) as visitors')->pluck('visitors', 'page');

        $mvpVotes = $votes->where('kind', GameVote::MVP);
        $players = Player::query()->whereIn('id', $mvpVotes->pluck('choice')->map(fn ($id) => (int) $id)->unique())
            ->pluck('name', 'id');

        return $ids->map(function (int $id) use ($models, $views, $votes, $mvpVotes, $players, $reactions, $alerts, $online, $visitors) {
            /** @var Game|null $game */
            $game = $models->get($id);
            $winner = $votes->where('game_id', $id)->where('kind', GameVote::WINNER)->pluck('votes', 'choice');
            $mvp = $mvpVotes->where('game_id', $id)->sortByDesc('votes')->values();
            $leader = $mvp->first();

            return [
                'id' => $id,
                'label' => $game ? "{$game->homeTeam->name} x {$game->awayTeam->name}" : "Jogo apagado (#{$id})",
                'home' => $game?->homeTeam->name,
                'away' => $game?->awayTeam->name,
                'url' => $game?->publicUrl(),
                'competition' => $game?->competition,
                'channel' => $game?->channel?->name,
                'status' => $game?->status->value,
                'status_label' => $game?->status->label(),
                'kickoff_at' => $game?->kickoff_at?->toIso8601ZuluString(),
                'views' => (int) ($views[$id] ?? 0),
                'visitors' => (int) ($visitors["game:{$id}"] ?? 0),
                'online' => (int) ($online[$id] ?? 0),
                'winner' => [
                    'home' => (int) ($winner['home'] ?? 0),
                    'draw' => (int) ($winner['draw'] ?? 0),
                    'away' => (int) ($winner['away'] ?? 0),
                ],
                'mvp' => [
                    'total' => (int) $mvp->sum('votes'),
                    'top' => $mvp->take(3)->map(fn (object $row) => [
                        'name' => (string) ($players[(int) $row->choice] ?? 'Jogador removido'),
                        'votes' => (int) $row->votes,
                    ])->all(),
                ],
                'mvp_leader' => $leader ? (string) ($players[(int) $leader->choice] ?? 'Jogador removido') : null,
                'reactions' => (int) ($reactions[$id] ?? 0),
                'alerts' => (int) ($alerts[$id] ?? 0),
            ];
        })->all();
    }

    /** @return array<int, array{source: string, label: string, visitors: int}> */
    private function sources(): array
    {
        return DB::table('analytics_visitors')
            ->where('day', '>=', $this->thirtyDaysAgo())
            ->groupBy('source')
            ->selectRaw('source, count(*) as visitors')
            ->orderByDesc('visitors')
            ->limit(12)
            ->get()
            ->map(fn (object $row) => [
                'source' => (string) $row->source,
                'label' => self::SOURCES[$row->source] ?? (string) $row->source,
                'visitors' => (int) $row->visitors,
            ])
            ->values()
            ->all();
    }

    /** @return array{mobile: int, desktop: int} */
    private function devices(): array
    {
        $devices = DB::table('analytics_visitors')
            ->where('day', '>=', $this->thirtyDaysAgo())
            ->groupBy('device')
            ->selectRaw('device, count(*) as visitors')
            ->pluck('visitors', 'device');

        return ['mobile' => (int) ($devices['mobile'] ?? 0), 'desktop' => (int) ($devices['desktop'] ?? 0)];
    }

    /**
     * @param  array<int, array{page: string, game_id: int|null, channel_id: int|null, online: int}>  $onlinePages
     * @return array<int, array<string, mixed>>
     */
    private function channels(array $onlinePages): array
    {
        $total = DB::table('analytics_hourly')->whereNotNull('channel_id')->groupBy('channel_id')
            ->selectRaw('channel_id, sum(views) as views')->pluck('views', 'channel_id');
        $today = DB::table('analytics_hourly')->whereNotNull('channel_id')->where('hour', '>=', $this->utc($this->todayStart))
            ->groupBy('channel_id')->selectRaw('channel_id, sum(views) as views')->pluck('views', 'channel_id');
        $online = collect($onlinePages)->whereNotNull('channel_id')->groupBy('channel_id')->map(fn (Collection $rows) => $rows->sum('online'));

        return Channel::query()
            ->whereIn('id', collect([...$total->keys(), ...$online->keys()])->map(fn ($id) => (int) $id)->unique())
            ->get()
            ->map(fn (Channel $channel) => [
                'id' => $channel->id,
                'name' => $channel->name,
                'url' => $channel->url(),
                'views_total' => (int) ($total[$channel->id] ?? 0),
                'views_today' => (int) ($today[$channel->id] ?? 0),
                'online' => (int) ($online[$channel->id] ?? 0),
            ])
            ->sortByDesc(fn (array $row) => $row['online'] * 1000000 + $row['views_total'])
            ->values()
            ->all();
    }

    private function thirtyDaysAgo(): string
    {
        return $this->now->setTimezone((string) config('lanceaovivo.timezone'))->subDays(29)->format('Y-m-d');
    }

    /**
     * Names and links for page keys (game:5, channel:3, home…).
     *
     * @param  array<int, string>  $pages
     */
    private function describePages(array $pages): void
    {
        $pages = array_values(array_diff(array_unique($pages), array_keys($this->pageInfo)));
        $ids = fn (string $prefix) => collect($pages)
            ->filter(fn (string $page) => str_starts_with($page, $prefix))
            ->map(fn (string $page) => (int) substr($page, strlen($prefix)))
            ->all();

        $games = Game::query()->with('homeTeam', 'awayTeam', 'channel')->whereIn('id', $ids('game:'))->get()->keyBy('id');
        $channels = Channel::query()->whereIn('id', $ids('channel:'))->get()->keyBy('id');

        foreach ($pages as $page) {
            [$kind, $id] = array_pad(explode(':', $page, 2), 2, null);
            $id = (int) $id;

            $this->pageInfo[$page] = match ($kind) {
                'game' => ($game = $games->get($id))
                    ? ['label' => "{$game->homeTeam->name} x {$game->awayTeam->name}".($game->channel ? " · {$game->channel->name}" : ''), 'url' => $game->publicUrl(), 'kind' => 'game']
                    : ['label' => "Jogo apagado (#{$id})", 'url' => null, 'kind' => 'game'],
                'channel' => ($channel = $channels->get($id))
                    ? ['label' => "Canal {$channel->name}", 'url' => $channel->url(), 'kind' => 'channel']
                    : ['label' => "Canal apagado (#{$id})", 'url' => null, 'kind' => 'channel'],
                'home' => ['label' => 'Página inicial', 'url' => route('home'), 'kind' => 'site'],
                'grenal' => ['label' => 'Especial Grenal', 'url' => route('grenal'), 'kind' => 'site'],
                'hosted.home' => ['label' => 'Canais: página inicial', 'url' => route('hosted.home'), 'kind' => 'site'],
                'hosted.register' => ['label' => 'Cadastro de canal', 'url' => route('hosted.register'), 'kind' => 'site'],
                default => ['label' => $page, 'url' => null, 'kind' => 'site'],
            };
        }
    }

    /** @return array{page: string, label: string, url: string|null, kind: string} */
    private function page(string $page): array
    {
        $this->describePages([$page]);

        return ['page' => $page, ...$this->pageInfo[$page]];
    }
}
