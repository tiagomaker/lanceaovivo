import type {
    EventTypeCode,
    GameEvent,
    GameSummary,
    LineupPlayer,
    PositionCode,
    StatKey,
} from '@/types';

export const TIMEZONE = 'America/Sao_Paulo';

export const STAT_LABELS: Record<StatKey, string> = {
    possession: 'Posse de bola',
    shots: 'Finalizações',
    shots_on_target: 'No alvo',
    corners: 'Escanteios',
    fouls: 'Faltas',
    offsides: 'Impedimentos',
};

export const STAT_KEYS = Object.keys(STAT_LABELS) as StatKey[];

const POSITION_RANK: Record<PositionCode, number> = {
    GK: 0,
    DF: 1,
    MF: 2,
    FW: 3,
};

export function byPosition<
    T extends { position: PositionCode; number: number },
>(a: T, b: T): number {
    return (
        POSITION_RANK[a.position] - POSITION_RANK[b.position] ||
        a.number - b.number
    );
}

export const GOAL_TYPES: EventTypeCode[] = ['goal', 'penalty_goal', 'own_goal'];

export function isGoal(event: Pick<GameEvent, 'type'>): boolean {
    return GOAL_TYPES.includes(event.type);
}

/** Event minute as narrators write it: 23', 45+2'. */
export function eventMinute(
    event: Pick<GameEvent, 'minute' | 'extra_minute' | 'period' | 'type'>,
): string {
    if (event.period === 'scheduled') {
        return 'Pré';
    }

    if (event.period === 'half_time') {
        return 'Int';
    }

    return event.extra_minute
        ? `${event.minute}+${event.extra_minute}'`
        : `${event.minute}'`;
}

/** Kickoff in the league's timezone, e.g. "sáb, 6 de dez, 16:00". */
export function formatKickoff(
    iso: string,
    style: 'long' | 'time' | 'day' = 'long',
): string {
    const date = new Date(iso);
    const options: Intl.DateTimeFormatOptions =
        style === 'time'
            ? { hour: '2-digit', minute: '2-digit' }
            : style === 'day'
              ? { weekday: 'short', day: 'numeric', month: 'short' }
              : {
                    weekday: 'short',
                    day: 'numeric',
                    month: 'short',
                    hour: '2-digit',
                    minute: '2-digit',
                };

    return new Intl.DateTimeFormat('pt-BR', { ...options, timeZone: TIMEZONE })
        .format(date)
        .replace(/\./g, '');
}

/** Pick black or white text for a team colour. */
export function readableOn(hex: string): string {
    const value = hex.replace('#', '');
    const full =
        value.length === 3
            ? value
                  .split('')
                  .map((c) => c + c)
                  .join('')
            : value;
    const r = parseInt(full.slice(0, 2), 16);
    const g = parseInt(full.slice(2, 4), 16);
    const b = parseInt(full.slice(4, 6), 16);
    const luminance = (0.299 * r + 0.587 * g + 0.114 * b) / 255;

    return luminance > 0.6 ? '#0b1f17' : '#ffffff';
}

/** Splits "4-2-3-1" into rows of outfield players, defence first. */
export function formationRows(
    formation: string,
    starters: LineupPlayer[],
): LineupPlayer[][] {
    const sorted = [...starters].sort(byPosition);
    const goalkeeper = sorted.find((p) => p.position === 'GK') ?? sorted[0];
    const outfield = sorted.filter((p) => p !== goalkeeper);
    const counts = formation
        .split('-')
        .map((n) => parseInt(n, 10))
        .filter((n) => n > 0);

    const rows: LineupPlayer[][] = goalkeeper ? [[goalkeeper]] : [];
    let cursor = 0;

    counts.forEach((count, index) => {
        const take =
            index === counts.length - 1 ? outfield.length - cursor : count;
        rows.push(outfield.slice(cursor, cursor + take));
        cursor += take;
    });

    return rows.filter((row) => row.length > 0);
}

export type PlayerMarks = {
    goals: number;
    ownGoals: number;
    yellow: boolean;
    red: boolean;
    subbedOff: string | null;
    subbedOn: string | null;
};

/** What happened to each player so far, derived from the narration. */
export function playerMarks(events: GameEvent[]): Map<number, PlayerMarks> {
    const marks = new Map<number, PlayerMarks>();
    const get = (id: number): PlayerMarks => {
        if (!marks.has(id)) {
            marks.set(id, {
                goals: 0,
                ownGoals: 0,
                yellow: false,
                red: false,
                subbedOff: null,
                subbedOn: null,
            });
        }

        return marks.get(id)!;
    };

    for (const event of [...events].reverse()) {
        const id = event.player?.id;

        if (!id) {
            continue;
        }

        switch (event.type) {
            case 'goal':
            case 'penalty_goal':
                get(id).goals++;
                break;
            case 'own_goal':
                get(id).ownGoals++;
                break;
            case 'yellow_card':
                get(id).yellow = true;
                break;
            case 'second_yellow':
            case 'red_card':
                get(id).red = true;
                break;
            case 'substitution':
                get(id).subbedOn = eventMinute(event);

                if (event.related_player) {
                    get(event.related_player.id).subbedOff = eventMinute(event);
                }

                break;
        }
    }

    return marks;
}

export function scorers(
    game: Pick<GameSummary, 'home_team' | 'away_team'>,
    events: GameEvent[],
) {
    const lines = { home: [] as string[], away: [] as string[] };

    for (const event of [...events].reverse()) {
        if (!isGoal(event) || !event.team_id) {
            continue;
        }

        const scoredFor =
            event.type === 'own_goal'
                ? event.team_id === game.home_team.id
                    ? 'away'
                    : 'home'
                : event.team_id === game.home_team.id
                  ? 'home'
                  : 'away';
        const name = event.player ? surname(event.player.name) : 'Gol';
        const suffix =
            event.type === 'penalty_goal'
                ? ' (pên)'
                : event.type === 'own_goal'
                  ? ' (contra)'
                  : '';

        lines[scoredFor].push(`${name} ${eventMinute(event)}${suffix}`);
    }

    return lines;
}

export function surname(name: string): string {
    const parts = name.trim().split(/\s+/);

    return parts.length > 1 ? parts.slice(1).join(' ') : parts[0];
}

/**
 * Public match page, as the server built it: /5/gremio-x-mirassol-... on the
 * main site, /canal/5/... for a channel's game on the hosted domain.
 */
export function matchUrl(game: Pick<GameSummary, 'url'>): string {
    return game.url;
}
