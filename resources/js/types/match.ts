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
};

export type GameSummary = {
    id: number;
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
    lineups: { home: Lineup; away: Lineup };
    events: GameEvent[];
};

export type Side = 'home' | 'away';
