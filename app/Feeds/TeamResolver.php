<?php

namespace App\Feeds;

use App\Enums\Position;
use App\Feeds\Data\PlayerData;
use App\Feeds\Data\TeamData;
use App\Models\Player;
use App\Models\Team;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Finds the local club and players behind a source's ids, linking ones that
 * already exist and creating the rest, so imported matches reuse the teams
 * the narrator already set up, whichever site the data comes from.
 *
 * Each record keeps the id of the first source that linked it; other sources
 * find it again by name (and, for players, by shirt number).
 */
class TeamResolver
{
    /** @var array<int, Collection<int, Player>> */
    private array $squads = [];

    /** @var array<int, array<string, Player>> team id => external id => player, for this run */
    private array $linked = [];

    /** Whose teams to look in and create: a channel's, or the main site's (null). */
    private ?int $channelId = null;

    public function __construct(private readonly CrestDownloader $crests) {}

    public function inChannel(?int $channelId): static
    {
        if ($channelId !== $this->channelId) {
            $this->channelId = $channelId;
            $this->squads = [];
            $this->linked = [];
        }

        return $this;
    }

    public function team(TeamData $data): Team
    {
        $team = Team::query()->inChannel($this->channelId)->where('external_id', $data->externalId)->first();

        if (! $team) {
            $wanted = $this->normalize($data->name);
            $team = Team::query()->inChannel($this->channelId)->get()->first(fn (Team $t) => $this->normalize($t->name) === $wanted);
            if ($team && $team->external_id === null) {
                $team->forceFill(['external_id' => $data->externalId])->save();
            }
        }

        if (! $team) {
            $team = new Team([
                'name' => mb_substr($data->name, 0, 255),
                'short_name' => $data->shortName,
                'primary_color' => $data->primaryColor ?? '#1f7a4d',
                'secondary_color' => $data->secondaryColor ?? '#ffffff',
                'crest_link' => $data->logoUrl,
            ]);
            $team->external_id = $data->externalId;
            $team->channel_id = $this->channelId;
            $team->save();
        }

        // Keep a copy of the source's crest, so shared links show it. A crest
        // the narrator chose (uploaded, linked elsewhere or drawn) stays.
        // Downloaded once the current transaction is saved, never while it
        // holds the database (at once when there is none).
        if (! $team->crest_path && $data->logoUrl && $team->crest_link === $data->logoUrl) {
            DB::afterCommit(fn () => $this->crests->adopt($team));
        }

        return $team;
    }

    /** @param  list<PlayerData>  $players */
    public function syncSquad(Team $team, array $players): void
    {
        foreach ($players as $player) {
            $this->player($team, $player);
        }
    }

    public function player(Team $team, PlayerData $data): Player
    {
        if (isset($this->linked[$team->id][$data->externalId])) {
            return $this->linked[$team->id][$data->externalId];
        }

        $squad = $this->squads[$team->id] ??= Player::query()->where('team_id', $team->id)->get();

        $player = $squad->first(fn (Player $p) => $p->external_id === $data->externalId)
            ?? $this->byName($squad, $data)
            ?? $this->byNumber($squad, $data);

        if ($player && $player->external_id === null) {
            $player->forceFill(['external_id' => $data->externalId])->save();
        }

        if (! $player) {
            $player = new Player([
                'team_id' => $team->id,
                'name' => mb_substr($data->name, 0, 255),
                'number' => max(0, min(255, $data->number ?? 0)),
                'position' => $data->position ?? Position::Midfielder,
            ]);
            $player->external_id = $data->externalId;
            $player->save();
            $squad->push($player);
        }

        return $this->linked[$team->id][$data->externalId] = $player;
    }

    /** @param  Collection<int, Player>  $squad */
    private function byName(Collection $squad, PlayerData $data): ?Player
    {
        $wanted = $this->normalize($data->name);

        return $squad->first(fn (Player $p) => $this->normalize($p->name) === $wanted);
    }

    /**
     * Same shirt number and a shared name ("Josué" and "Josué Pesqueira"):
     * sites rarely spell a player the same way.
     *
     * @param  Collection<int, Player>  $squad
     */
    private function byNumber(Collection $squad, PlayerData $data): ?Player
    {
        if (! $data->number) {
            return null;
        }

        $tokens = $this->tokens($data->name);
        $matches = $squad->filter(fn (Player $p) => $p->number === $data->number
            && array_intersect($tokens, $this->tokens($p->name)));

        return $matches->count() === 1 ? $matches->first() : null;
    }

    /** @return list<string> */
    private function tokens(string $name): array
    {
        return array_values(array_filter(explode(' ', $this->normalize($name)), fn (string $t) => strlen($t) >= 3));
    }

    private function normalize(string $name): string
    {
        return Str::of($name)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', ' ')->trim()->toString();
    }
}
