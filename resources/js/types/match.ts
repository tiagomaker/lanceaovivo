export type GameStatus =
    | 'scheduled'
    | 'first_half'
    | 'half_time'
    | 'second_half'
    | 'finished';

export type PositionCode = 'GK' | 'DF' | 'MF' | 'FW';

export type EventTypeCode =
    | 'comment'
    | 'goal'
    | 'penalty_goal'
    | 'own_goal'
    | 'penalty_missed'
    | 'yellow_card'
    | 'second_yellow'
    | 'red_card'
    | 'substitution'
    | 'chance'
    | 'save'
    | 'var'
    | 'injury'
    | 'whistle';

export type Option<T extends string = string> = { value: T; label: string };

export type Team = {
    id: number;
    name: string;
    short_name: string;
    city: string | null;
    coach: string | null;
    primary_color: string;
    secondary_color: string;
    crest_shape: CrestShape;
    /** Official crest image (uploaded or linked); null draws the crest from the shape and colours. */
    crest_url: string | null;
    players_count?: number;
};

export type CrestShape =
    | 'classic'
    | 'round'
    | 'iberian'
    | 'hexagon'
    | 'square'
    | 'crown';

export type Player = {
    id: number;
    team_id: number;
    name: string;
    number: number;
    position: PositionCode;
};

export type LineupPlayer = Player & { is_captain: boolean };

export type Lineup = { starters: LineupPlayer[]; bench: LineupPlayer[] };

export type StatKey =
    | 'possession'
    | 'shots'
    | 'shots_on_target'
    | 'corners'
    | 'fouls'
    | 'offsides';

export type SideStats = Record<StatKey, number>;

export type GameEvent = {
    id: number;
    type: EventTypeCode;
    type_label: string;
    team_id: number | null;
    period: GameStatus | null;
    minute: number;
    extra_minute: number | null;
    text: string;
    player: Player | null;
    related_player: Player | null;
    created_at: string | null;
    /** Online source the lance was imported from (espn, ge, uol); null when typed in the panel. */
    source: string | null;
    /** An imported lance the narrator edited; syncs no longer overwrite it. */
    locked: boolean;
};

export type GameSummary = {
    id: number;
    /** Readable part of the public address: gremio-x-mirassol-campeonato-brasileiro */
    slug: string;
    /** Path of the public match page, on the game's own domain. */
    url: string;
    competition: string;
    round: string | null;
    venue: string | null;
    kickoff_at: string;
    status: GameStatus;
    status_label: string;
    is_live: boolean;
    period_started_at: string | null;
    home_score: number;
    away_score: number;
    home_team: Team;
    away_team: Team;
    server_time: string;
};

export type GamePayload = GameSummary & {
    referee: string | null;
    home_formation: string;
    away_formation: string;
    stats: { home: SideStats; away: SideStats };
    show_stats: boolean;
    interactions_enabled: boolean;
    lineups: { home: Lineup; away: Lineup };
    events: GameEvent[];
};

export type Side = 'home' | 'away';

export type FeedOption =
    | 'score'
    | 'events'
    | 'narration'
    | 'lineups'
    | 'stats'
    | 'details';

/** The automatic narration attached to a match (admin only). */
export type GameFeed = {
    id: number;
    provider: string;
    provider_label: string;
    source_url: string | null;
    enabled: boolean;
    interval_seconds: number;
    options: Record<FeedOption, boolean>;
    last_synced_at: string | null;
    next_sync_at: string | null;
    last_error: string | null;
    dismissed_count: number;
};

type ListingTeam = {
    name: string;
    short_name: string;
    logo: string | null;
    score: number | null;
};

/** A match on an online source's fixture list, before it is imported. */
export type MatchListing = {
    provider: string;
    external_id: string;
    league: string;
    kickoff_at: string;
    state: 'pre' | 'in' | 'post';
    status_label: string;
    home: ListingTeam;
    away: ListingTeam;
    venue: string | null;
    /** Local game already created from this match, if any. */
    game_id: number | null;
};

export type WinnerChoice = 'home' | 'draw' | 'away';

export type FanInteractions = {
    winner: Record<WinnerChoice, number> & { total: number };
    mvp: {
        total: number;
        top: (Player & { votes: number })[];
    };
    /** event id => emoji key => count */
    reactions: Record<string, Record<string, number>>;
};

export type FanChoices = {
    winner: WinnerChoice | null;
    mvp: number | null;
    /** "eventId:emoji" */
    reactions: string[];
};

export type GoalAlerts = { enabled: boolean; followers: number };

export type StandingsRow = {
    team_id: string;
    name: string;
    short_name: string;
    logo: string | null;
    rank: number;
    official_rank: number;
    change: number;
    played: number;
    wins: number;
    draws: number;
    losses: number;
    goals_for: number;
    goals_against: number;
    goal_diff: number;
    points: number;
    zone: { label: string; color: string } | null;
    /** Set while the team is playing: the table counts this score. */
    live: {
        for: number;
        against: number;
        opponent: string;
        clock: string;
        home: boolean;
        result: 'win' | 'draw' | 'loss';
    } | null;
    side: Side | null;
};

export type Standings = {
    league: string;
    name: string;
    season: string | null;
    live: boolean;
    groups: {
        name: string | null;
        rows: StandingsRow[];
        has_match_team: boolean;
    }[];
    zones: { label: string; color: string }[];
    updated_at: string;
};

/** A channel: someone's own broadcasts at meu.lanceaovivo.com.br/slug. */
export type ChannelSummary = {
    id: number;
    name: string;
    slug: string;
    /** Absolute address of the channel's public page. */
    url: string;
    /** "meu.lanceaovivo.com.br/slug", for display. */
    address: string;
};
