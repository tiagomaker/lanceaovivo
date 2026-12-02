<?php

namespace App\Jobs;

use App\Enums\EventType;
use App\Models\GameEvent;
use App\Models\PushSubscription;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/** "GOL do Flamengo!" on the phones of everyone who follows the match. */
class SendGoalNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $eventId) {}

    public static function enabled(): bool
    {
        return filled(config('push.public_key')) && filled(config('push.private_key'));
    }

    public function handle(): void
    {
        $event = GameEvent::query()->with('game.homeTeam', 'game.awayTeam', 'player')->find($this->eventId);
        if (! $event || ! $event->type->isGoal() || ! self::enabled()) {
            return;
        }

        $game = $event->game;

        // A source connected late brings old goals in: those are news to nobody.
        [$minuteNow] = $game->currentMinute();
        if ($game->status->isRunning() && $minuteNow - $event->minute > 10) {
            return;
        }

        $subscriptions = $game->pushSubscriptions()->get();
        if ($subscriptions->isEmpty()) {
            return;
        }

        // An own goal counts for the other side.
        $forHome = ($event->team_id === $game->home_team_id) !== ($event->type === EventType::OwnGoal);
        $scorer = $forHome ? $game->homeTeam : $game->awayTeam;

        $push = new WebPush(
            ['VAPID' => [
                'subject' => config('push.subject'),
                'publicKey' => config('push.public_key'),
                'privateKey' => config('push.private_key'),
            ]],
            ['TTL' => (int) config('push.ttl', 600), 'urgency' => 'high', 'topic' => "game-{$game->id}"],
        );

        $payload = (string) json_encode(self::payload($event, $scorer->name, $scorer->crestUrl()), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        foreach ($subscriptions as $subscription) {
            $push->queueNotification(new Subscription(
                $subscription->endpoint,
                $subscription->public_key,
                $subscription->auth_token,
                $subscription->content_encoding,
            ), $payload);
        }

        foreach ($push->flush() as $report) {
            // The browser unsubscribed or the subscription expired: forget it.
            if ($report->isSubscriptionExpired()) {
                PushSubscription::query()
                    ->where('endpoint_hash', PushSubscription::hashEndpoint($report->getEndpoint()))
                    ->delete();
            }
        }
    }

    /** @return array<string, string> */
    public static function payload(GameEvent $event, string $scorerName, ?string $crest): array
    {
        $game = $event->game;
        $minute = $event->minute.($event->extra_minute ? "+{$event->extra_minute}" : '')."'";
        $who = $event->player
            ? ' · '.$event->player->name.($event->type === EventType::OwnGoal ? ' (contra)' : '')
            : '';

        return [
            'title' => "⚽ GOL do {$scorerName}!",
            'body' => "{$game->homeTeam->short_name} {$game->home_score} x {$game->away_score} {$game->awayTeam->short_name} · {$minute}{$who}",
            'url' => route('games.show', $game, absolute: false),
            'tag' => "game-{$game->id}",
            'icon' => $crest ?? '/icon-192.png',
        ];
    }
}
