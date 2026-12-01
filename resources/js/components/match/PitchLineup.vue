<script setup lang="ts">
import { computed } from 'vue';
import TeamCrest from '@/components/match/TeamCrest.vue';
import {
    byPosition,
    formationRows,
    playerMarks,
    readableOn,
    surname,
} from '@/lib/match';
import type { GamePayload, LineupPlayer, Side, Team } from '@/types';

const props = defineProps<{ game: GamePayload }>();

const W = 680;
const H = 1050;

type Marker = {
    player: LineupPlayer;
    x: number;
    y: number;
    side: Side;
};

const marks = computed(() => playerMarks(props.game.events));

function team(side: Side): Team {
    return side === 'home' ? props.game.home_team : props.game.away_team;
}

function formation(side: Side): string {
    return (
        (side === 'home'
            ? props.game.home_formation
            : props.game.away_formation) || '4-4-2'
    );
}

function place(side: Side): Marker[] {
    const starters = props.game.lineups[side].starters;

    if (starters.length === 0) {
        return [];
    }

    const rows = formationRows(formation(side), starters);
    const outfieldRows = rows.length - 1;
    const markers: Marker[] = [];

    rows.forEach((row, index) => {
        let y: number;

        if (index === 0) {
            y = 978;
        } else if (outfieldRows === 1) {
            y = 760;
        } else {
            y = 872 - ((index - 1) * (872 - 598)) / (outfieldRows - 1);
        }

        row.forEach((player, j) => {
            const x = (W * (j + 1)) / (row.length + 1);

            markers.push(
                side === 'home'
                    ? { player, x, y, side }
                    : { player, x: W - x, y: H - y, side },
            );
        });
    });

    return markers;
}

const markers = computed(() => [...place('home'), ...place('away')]);

const bench = computed(() =>
    (['home', 'away'] as Side[]).map((side) => ({
        side,
        team: team(side),
        players: [...props.game.lineups[side].bench].sort(byPosition),
    })),
);

const hasAnyLineup = computed(
    () =>
        props.game.lineups.home.starters.length > 0 ||
        props.game.lineups.away.starters.length > 0,
);

function shortName(player: LineupPlayer): string {
    const name = surname(player.name);

    return name.length > 13 ? `${name.slice(0, 12)}.` : name;
}

const stripes = Array.from({ length: 10 }, (_, i) => i);
</script>

<template>
    <section aria-labelledby="lineup-title" class="space-y-5">
        <h2 id="lineup-title" class="sr-only">Escalações</h2>

        <div class="overflow-hidden rounded-[14px] ring-1 ring-white/10">
            <div
                class="flex items-center justify-between gap-3 bg-pitch-deep/80 px-4 py-2.5 text-sm"
            >
                <span class="flex min-w-0 items-center gap-2">
                    <TeamCrest :team="game.away_team" class="h-6 w-5" />
                    <span class="truncate font-medium">{{
                        game.away_team.name
                    }}</span>
                </span>
                <span class="font-display text-lg font-bold text-flood">{{
                    formation('away')
                }}</span>
            </div>

            <svg
                :viewBox="`0 0 ${W} ${H}`"
                class="block h-auto w-full"
                role="img"
                :aria-label="`Campo com as escalações de ${game.home_team.name} e ${game.away_team.name}`"
            >
                <rect :width="W" :height="H" fill="#16573f" />
                <rect
                    v-for="i in stripes"
                    :key="i"
                    :y="i * (H / 10)"
                    :width="W"
                    :height="H / 20"
                    fill="#1d6b4e"
                    opacity="0.55"
                />

                <g
                    fill="none"
                    stroke="#eef3ec"
                    stroke-opacity="0.55"
                    stroke-width="3"
                >
                    <rect x="22" y="22" :width="W - 44" :height="H - 44" />
                    <line x1="22" :y1="H / 2" :x2="W - 22" :y2="H / 2" />
                    <circle :cx="W / 2" :cy="H / 2" r="88" />
                    <rect x="138" y="22" width="404" height="160" />
                    <rect x="242" y="22" width="196" height="56" />
                    <path d="M 270 182 A 88 88 0 0 0 410 182" />
                    <rect x="138" :y="H - 182" width="404" height="160" />
                    <rect x="242" :y="H - 78" width="196" height="56" />
                    <path
                        :d="`M 270 ${H - 182} A 88 88 0 0 1 410 ${H - 182}`"
                    />
                </g>
                <g fill="#eef3ec" fill-opacity="0.6">
                    <circle :cx="W / 2" :cy="H / 2" r="5" />
                    <circle :cx="W / 2" cy="132" r="4" />
                    <circle :cx="W / 2" :cy="H - 132" r="4" />
                </g>

                <text
                    v-if="!hasAnyLineup"
                    :x="W / 2"
                    :y="H / 2 - 120"
                    text-anchor="middle"
                    fill="#eef3ec"
                    fill-opacity="0.8"
                    font-size="28"
                >
                    Escalações ainda não divulgadas
                </text>

                <g
                    v-for="m in markers"
                    :key="`${m.side}-${m.player.id}`"
                    :transform="`translate(${m.x} ${m.y})`"
                    :opacity="
                        marks.get(m.player.id)?.subbedOff ||
                        marks.get(m.player.id)?.red
                            ? 0.55
                            : 1
                    "
                >
                    <title>{{ m.player.number }} {{ m.player.name }}</title>
                    <circle r="27" fill="#082419" fill-opacity="0.35" cy="3" />
                    <circle
                        r="26"
                        :fill="team(m.side).primary_color"
                        :stroke="team(m.side).secondary_color"
                        stroke-width="4"
                    />
                    <text
                        y="9"
                        text-anchor="middle"
                        :fill="readableOn(team(m.side).primary_color)"
                        font-family="Big Shoulders Display, sans-serif"
                        font-weight="800"
                        font-size="27"
                    >
                        {{ m.player.number }}
                    </text>

                    <g
                        v-if="m.player.is_captain"
                        transform="translate(-24 -22)"
                    >
                        <circle r="11" fill="#f2b33d" />
                        <text
                            y="5"
                            text-anchor="middle"
                            fill="#082419"
                            font-weight="800"
                            font-size="14"
                        >
                            C
                        </text>
                    </g>

                    <rect
                        v-if="marks.get(m.player.id)?.red"
                        x="16"
                        y="-32"
                        width="13"
                        height="18"
                        rx="2"
                        fill="#d9382c"
                        transform="rotate(12 22 -23)"
                    />
                    <rect
                        v-else-if="marks.get(m.player.id)?.yellow"
                        x="16"
                        y="-32"
                        width="13"
                        height="18"
                        rx="2"
                        fill="#f6d23a"
                        transform="rotate(12 22 -23)"
                    />

                    <g
                        v-if="(marks.get(m.player.id)?.goals ?? 0) > 0"
                        transform="translate(25 14)"
                    >
                        <circle
                            r="10"
                            fill="#ffffff"
                            stroke="#082419"
                            stroke-width="2"
                        />
                        <path
                            d="M0 -4 4 -1 2.5 4 -2.5 4 -4 -1Z"
                            fill="#082419"
                        />
                        <text
                            v-if="(marks.get(m.player.id)?.goals ?? 0) > 1"
                            x="14"
                            y="5"
                            fill="#eef3ec"
                            font-weight="800"
                            font-size="15"
                            stroke="#082419"
                            stroke-width="3"
                            paint-order="stroke"
                        >
                            ×{{ marks.get(m.player.id)?.goals }}
                        </text>
                    </g>

                    <text
                        y="52"
                        text-anchor="middle"
                        fill="#eef3ec"
                        font-size="21"
                        font-weight="600"
                        stroke="#082419"
                        stroke-opacity="0.85"
                        stroke-width="5"
                        stroke-linejoin="round"
                        paint-order="stroke"
                    >
                        {{ shortName(m.player) }}
                    </text>

                    <g
                        v-if="marks.get(m.player.id)?.subbedOff"
                        transform="translate(-26 18)"
                    >
                        <circle r="11" fill="#d9382c" />
                        <path
                            d="M0 5V-5M-4 1 0 5 4 1"
                            stroke="#fff"
                            stroke-width="2.4"
                            fill="none"
                            stroke-linecap="round"
                        />
                        <text
                            x="-14"
                            y="5"
                            text-anchor="end"
                            fill="#eef3ec"
                            font-size="15"
                            font-weight="700"
                            stroke="#082419"
                            stroke-width="3"
                            paint-order="stroke"
                        >
                            {{ marks.get(m.player.id)?.subbedOff }}
                        </text>
                    </g>
                </g>
            </svg>

            <div
                class="flex items-center justify-between gap-3 bg-pitch-deep/80 px-4 py-2.5 text-sm"
            >
                <span class="flex min-w-0 items-center gap-2">
                    <TeamCrest :team="game.home_team" class="h-6 w-5" />
                    <span class="truncate font-medium">{{
                        game.home_team.name
                    }}</span>
                </span>
                <span class="font-display text-lg font-bold text-flood">{{
                    formation('home')
                }}</span>
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div v-for="group in bench" :key="group.side">
                <h3 class="mb-2 flex items-center gap-2 text-sm text-chalk/70">
                    <span
                        class="h-3 w-1 rounded-full"
                        :style="{ backgroundColor: group.team.primary_color }"
                    />
                    Banco {{ group.team.short_name }}
                </h3>
                <p
                    v-if="group.players.length === 0"
                    class="text-sm text-chalk/50"
                >
                    Sem reservas cadastrados.
                </p>
                <ul v-else class="space-y-1 text-sm">
                    <li
                        v-for="player in group.players"
                        :key="player.id"
                        class="flex items-center gap-2"
                    >
                        <span
                            class="w-6 text-right font-display font-bold text-chalk/60"
                            >{{ player.number }}</span
                        >
                        <span
                            :class="
                                marks.get(player.id)?.subbedOn
                                    ? 'text-chalk'
                                    : 'text-chalk/75'
                            "
                        >
                            {{ player.name }}
                        </span>
                        <span
                            v-if="marks.get(player.id)?.subbedOn"
                            class="inline-flex items-center gap-1 text-xs font-semibold text-emerald-300"
                            :title="`Entrou aos ${marks.get(player.id)?.subbedOn}`"
                        >
                            <svg
                                viewBox="0 0 12 12"
                                class="size-3"
                                aria-hidden="true"
                            >
                                <path
                                    d="M6 10V2M2.5 5.5 6 2l3.5 3.5"
                                    stroke="currentColor"
                                    stroke-width="2"
                                    fill="none"
                                />
                            </svg>
                            {{ marks.get(player.id)?.subbedOn }}
                        </span>
                        <span
                            v-if="
                                marks.get(player.id)?.yellow ||
                                marks.get(player.id)?.red
                            "
                            class="inline-block h-3 w-2 rounded-[2px]"
                            :class="
                                marks.get(player.id)?.red
                                    ? 'bg-card-red'
                                    : 'bg-card-yellow'
                            "
                        />
                    </li>
                </ul>
            </div>
        </div>
    </section>
</template>
