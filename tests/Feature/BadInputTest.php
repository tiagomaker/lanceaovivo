<?php

namespace Tests\Feature;

use App\Enums\EventType;
use App\Enums\GameStatus;
use App\Models\Channel;
use App\Models\Game;
use App\Models\Player;
use App\Models\Team;
use App\Models\User;
use App\Support\Hosted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

/**
 * Whatever a form or a hand-made request sends, the site answers with a
 * validation message or a refusal, never a server error.
 */
class BadInputTest extends TestCase
{
    use RefreshDatabase;

    /** Every field name the site's forms and requests use. */
    private const FIELDS = [
        'away_formation', 'away_team_id', 'bench', 'captain_id', 'channel_name', 'channel_slug', 'choice', 'city', 'coach',
        'competition', 'content_encoding', 'crest_file', 'crest_link', 'crest_shape', 'crest_source', 'current_password', 'date', 'days',
        'email', 'emoji', 'enabled', 'endpoint', 'external_id', 'extra_minute', 'formation', 'home_formation', 'home_team_id',
        'interactions_enabled', 'interval_seconds', 'is_master', 'keys', 'kickoff_at', 'kickoff_local', 'league', 'leagues', 'minute',
        'name', 'number', 'options', 'password', 'password_confirmation', 'period', 'permissions', 'player_id', 'players', 'position',
        'primary_color', 'referee', 'related_player_id', 'round', 'secondary_color', 'short_name', 'show_stats', 'side', 'slug',
        'source_url', 'starters', 'stats', 'status', 'team_id', 'text', 'type', 'url', 'venue', 'code', 'recovery_code', 'token',
        'home', 'away', 'search', 'reaction', 'description',
    ];

    /** Routes left out: they end the session or aren't the site's own. */
    private const SKIP = ['logout', 'storage.local.upload', 'storage.local', 'profile.destroy', 'two-factor.disable'];

    private int $sent = 0;

    /** @var array<int, int> */
    private array $statuses = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response('', 500)]);
    }

    /** @return array<string, mixed> */
    private function payloads(): array
    {
        $all = fn (mixed $value) => array_fill_keys(self::FIELDS, $value);

        return [
            'nothing' => [],
            'lists' => $all(['a' => ['b' => 'c']]),
            'huge text' => $all(str_repeat('ç', 5000)),
            'huge number' => $all('99999999999999999999999'),
            'negative' => $all(-2147483649),
            'bad date' => $all('2026-02-31T25:61:00'),
            'null' => $all(null),
            'true' => $all(true),
            'lists of junk' => $all([['x' => [1]], 'abc', 99999999, null]),
            'unknown ids' => $all(999999),
        ];
    }

    /** @return array<string, string> */
    private function bindings(): array
    {
        $home = Team::factory()->create();
        $away = Team::factory()->create();
        $player = Player::factory()->create(['team_id' => $home->id]);
        $game = Game::factory()->create(['home_team_id' => $home->id, 'away_team_id' => $away->id, 'status' => GameStatus::FirstHalf]);
        $event = $game->events()->create(['type' => EventType::Chance, 'minute' => 10, 'period' => GameStatus::FirstHalf, 'team_id' => $home->id]);
        $channel = Channel::factory()->create();

        return [
            'game' => (string) $game->id, 'event' => (string) $event->id, 'team' => (string) $home->id,
            'player' => (string) $player->id, 'user' => (string) User::factory()->create()->id, 'channel' => (string) $channel->id,
        ];
    }

    /** @return list<Route> */
    private function routes(string ...$methods): array
    {
        return array_values(array_filter(Router::getRoutes()->getRoutes(), fn (Route $route) => $route->getDomain() === null
            && ! in_array($route->getName(), self::SKIP, true)
            && ! str_starts_with($route->uri(), '_')
            && ! str_starts_with($route->uri(), 'broadcasting')
            && array_intersect($methods, $route->methods())));
    }

    private function url(Route $route, array $bindings): string
    {
        return '/'.ltrim(preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $bindings[$m[1]] ?? '1', $route->uri()), '/');
    }

    public function test_no_form_or_request_ends_in_a_server_error(): void
    {
        $failures = [];

        foreach ($this->routes('POST', 'PUT', 'PATCH', 'DELETE') as $route) {
            $method = array_values(array_diff($route->methods(), ['HEAD']))[0];
            $url = $this->url($route, $this->bindings());
            $this->sent++;

            foreach ($this->payloads() as $label => $payload) {
                $this->refreshApplicationState();

                foreach (['form' => [], 'json' => ['Accept' => 'application/json']] as $kind => $headers) {
                    $status = $this->actingAs(User::factory()->master()->create())
                        ->call($method, $url, $payload, [], [], $this->transformHeadersToServerVars($headers))
                        ->getStatusCode();

                    $this->statuses[$status] = ($this->statuses[$status] ?? 0) + 1;
                    if ($status >= 500) {
                        $failures[] = "{$method} {$url} ({$label}, {$kind}): {$status}";
                    }
                }
            }
        }

        $this->assertSame([], $failures);
        $this->assertGreaterThan(40, $this->sent, 'Every form of the site was tried.');
    }

    public function test_no_page_breaks_with_odd_filters_in_the_address(): void
    {
        $bindings = $this->bindings();
        $query = '?date=2026-99-99&league[]=x&page=-1&q[]=a&period=abc&range[]=1&days=x&status[]=1&team=%00&sort=%27';
        $failures = [];

        foreach ($this->routes('GET') as $route) {
            if (str_contains($route->uri(), '{path}') || $route->getName() === null) {
                continue;
            }

            foreach ([null, User::factory()->master()->create()] as $user) {
                $request = $user ? $this->actingAs($user) : $this;
                $status = $request->get($this->url($route, $bindings).$query)->getStatusCode();

                if ($status >= 500) {
                    $failures[] = "GET {$route->uri()} (".($user ? 'master' : 'guest')."): {$status}";
                }
                auth()->logout();
            }
        }

        $this->assertSame([], $failures);
    }

    public function test_the_channel_sign_up_refuses_odd_input_with_a_message(): void
    {
        $url = 'http://'.Hosted::domain().'/cadastro';

        foreach ($this->payloads() as $label => $payload) {
            $response = $this->post($url, $payload);
            $where = $response->exception ? ': '.$response->exception->getMessage().' at '.$response->exception->getFile().':'.$response->exception->getLine() : '';
            $this->assertLessThan(500, $response->getStatusCode(), "Sign-up with {$label}{$where}");
            auth()->logout();
        }
    }

    private function refreshApplicationState(): void
    {
        auth()->forgetGuards();
        $this->flushSession();
    }
}
