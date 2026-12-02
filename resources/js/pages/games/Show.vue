<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { useEchoPublic } from '@laravel/echo-vue';
import { ChevronLeft } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import EventTimeline from '@/components/match/EventTimeline.vue';
import FanPolls from '@/components/match/FanPolls.vue';
import GoalAlerts from '@/components/match/GoalAlerts.vue';
import GoalOverlay from '@/components/match/GoalOverlay.vue';
import PitchLineup from '@/components/match/PitchLineup.vue';
import PublicShell from '@/components/match/PublicShell.vue';
import ShareMatch from '@/components/match/ShareMatch.vue';
import StandingsTable from '@/components/match/StandingsTable.vue';
import StatsBars from '@/components/match/StatsBars.vue';
import TeamCrest from '@/components/match/TeamCrest.vue';
import { useLiveFallback } from '@/composables/useLiveFallback';
import { useMatchClock } from '@/composables/useMatchClock';
import { fanRequest, FanError } from '@/lib/fan';
import type { FanResponse } from '@/lib/fan';
import { formatKickoff, scorers } from '@/lib/match';
import { home } from '@/routes';
import { react as reactRoute } from '@/routes/games';
import { mvp as mvpRoute, winner as winnerRoute } from '@/routes/games/vote';
import type {
    ChannelSummary,
    FanChoices,
    FanInteractions,
    GamePayload,
    Standings,
    Team,
    WinnerChoice,
} from '@/types';

const props = defineProps<{
    game: GamePayload;
    interactions: FanInteractions;
    mine: FanChoices;
    reactionEmojis: Record<string, string>;
    pushKey: string | null;
    /** The channel the game belongs to; null on the main site. */
    channel: ChannelSummary | null;
    /** Deferred: undefined while loading, null when the competition has no table. */
    standings?: Standings | null;
}>();

const game = ref<GamePayload>(props.game);

// Partial reloads (polling fallback) replace the prop; keep the local copy in sync.
watch(
    () => props.game,
    (value) => (game.value = value),
);

useEchoPublic<{ game: GamePayload }>(
    `games.${props.game.id}`,
    '.game.updated',
    (event) => {
        game.value = event.game;
    },
);

useLiveFallback(['game', 'interactions']);

/* League table: refreshed every minute while this match or the round is live. */
const standingsPoll = usePoll(
    60_000,
    { only: ['standings'] },
    { autoStart: false },
);
watch(
    () => !!props.standings && (props.standings.live || game.value.is_live),
    (live) => (live ? standingsPoll.start() : standingsPoll.stop()),
    { immediate: true },
);

/* Polls and reactions from the people watching. */
const interactions = ref<FanInteractions>(props.interactions);
const mine = ref<FanChoices>(props.mine);
const fanError = ref<string | null>(null);
const voting = ref(false);

watch(
    () => props.interactions,
    (value) => (interactions.value = value),
);

useEchoPublic<{ interactions: FanInteractions }>(
    `games.${props.game.id}`,
    '.interactions.updated',
    (event) => {
        interactions.value = event.interactions;
    },
);

async function sendFan(url: string, body: Record<string, unknown>) {
    fanError.value = null;

    try {
        const data = await fanRequest<FanResponse>(url, 'post', body);
        if (data) {
            interactions.value = data.interactions;
            mine.value = data.mine;
        }
    } catch (e) {
        fanError.value =
            e instanceof FanError ? e.message : 'Sem conexão. Tente de novo.';
    }
}

async function voteWinner(choice: WinnerChoice) {
    voting.value = true;
    await sendFan(winnerRoute(game.value.id).url, { choice });
    voting.value = false;
}

async function voteMvp(playerId: number) {
    voting.value = true;
    await sendFan(mvpRoute(game.value.id).url, { player_id: playerId });
    voting.value = false;
}

// Reactions answer at once; the server's count arrives right after.
function react(eventId: number, emoji: string) {
    const key = `${eventId}:${emoji}`;
    const had = mine.value.reactions.includes(key);
    const counts = { ...interactions.value.reactions[eventId] };

    counts[emoji] = Math.max(0, (counts[emoji] ?? 0) + (had ? -1 : 1));
    interactions.value = {
        ...interactions.value,
        reactions: { ...interactions.value.reactions, [eventId]: counts },
    };
    mine.value = {
        ...mine.value,
        reactions: had
            ? mine.value.reactions.filter((r) => r !== key)
            : [...mine.value.reactions, key],
    };

    sendFan(reactRoute({ game: game.value.id, event: eventId }).url, {
        emoji,
    });
}

const clock = useMatchClock(game);
const goals = computed(() => scorers(game.value, game.value.events));
const started = computed(() => game.value.status !== 'scheduled');
const score = computed(
    () => `${game.value.home_score}–${game.value.away_score}`,
);

const title = computed(() => {
    const { home_team: h, away_team: a } = game.value;

    return started.value
        ? `${h.short_name} ${game.value.home_score}–${game.value.away_score} ${a.short_name} (${clock.label.value})`
        : `${h.name} x ${a.name}`;
});

/* Goal celebration: only for goals that arrive while the page is open. */
const celebrating = ref<Team | null>(null);
let celebrationTimer: ReturnType<typeof setTimeout> | undefined;

watch(
    () => [game.value.home_score, game.value.away_score] as const,
    ([homeNow, awayNow], [homeBefore, awayBefore]) => {
        const scorer =
            homeNow > homeBefore
                ? game.value.home_team
                : awayNow > awayBefore
                  ? game.value.away_team
                  : null;

        if (!scorer) {
            return;
        }

        celebrating.value = scorer;
        clearTimeout(celebrationTimer);
        celebrationTimer = setTimeout(() => (celebrating.value = null), 3200);
    },
);

onBeforeUnmount(() => clearTimeout(celebrationTimer));

/* Mobile tabs; on large screens every panel is visible. */
const allTabs = [
    { id: 'narracao', label: 'Narração' },
    { id: 'torcida', label: 'Torcida' },
    { id: 'escalacoes', label: 'Escalações' },
    { id: 'estatisticas', label: 'Estatísticas' },
    { id: 'tabela', label: 'Tabela' },
] as const;

type TabId = (typeof allTabs)[number]['id'];

// The narrator can hide the stats from the public at any moment.
const tabs = computed(() =>
    allTabs.filter(
        (t) =>
            (t.id !== 'estatisticas' || game.value.show_stats) &&
            (t.id !== 'torcida' || game.value.interactions_enabled) &&
            (t.id !== 'tabela' || !!props.standings),
    ),
);

const tab = ref<TabId>('narracao');

watch(tabs, (list) => {
    if (!list.some((t) => t.id === tab.value)) {
        tab.value = 'narracao';
    }
});

function moveTab(step: number) {
    const list = tabs.value;
    const index = list.findIndex((t) => t.id === tab.value);
    const next = list[(index + step + list.length) % list.length];

    tab.value = next.id;
    document.getElementById(`tab-${next.id}`)?.focus();
}
</script>

<template>
    <Head :title="title" />

    <PublicShell :channel="channel">
        <GoalOverlay :team="celebrating" :score="score" />

        <!-- Scoreboard -->
        <section
            class="pitch-stripes relative overflow-hidden border-b border-white/[0.08] bg-pitch"
        >
            <div class="mx-auto max-w-6xl px-4 pt-5 pb-8 sm:px-6 sm:pb-10">
                <div
                    class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-chalk/70"
                >
                    <Link
                        :href="channel ? channel.url : home()"
                        class="-my-1.5 -ml-1.5 inline-flex items-center gap-1 rounded-md px-1.5 py-2.5 hover:text-chalk focus-visible:outline-2 focus-visible:outline-flood"
                    >
                        <ChevronLeft class="size-4" aria-hidden="true" />
                        Todos os jogos
                    </Link>
                    <span class="font-medium text-chalk">{{
                        game.competition
                    }}</span>
                    <span v-if="game.round">{{ game.round }}</span>
                    <span v-if="game.venue">{{ game.venue }}</span>
                </div>

                <div
                    class="mt-7 grid grid-cols-[1fr_auto_1fr] items-start gap-3 sm:gap-8"
                >
                    <!-- Home -->
                    <div
                        class="flex flex-col items-center gap-3 text-center sm:flex-row sm:justify-end sm:text-right"
                    >
                        <div class="order-2 min-w-0 sm:order-1">
                            <h1
                                class="font-display text-xl leading-tight font-extrabold sm:text-3xl lg:text-4xl"
                            >
                                {{ game.home_team.name }}
                            </h1>
                            <ul
                                v-if="goals.home.length"
                                class="mt-2 hidden space-y-0.5 text-sm text-chalk/75 sm:block"
                            >
                                <li v-for="(line, i) in goals.home" :key="i">
                                    {{ line }}
                                </li>
                            </ul>
                        </div>
                        <TeamCrest
                            :team="game.home_team"
                            class="order-1 h-16 w-14 shrink-0 sm:order-2 sm:h-24 sm:w-20"
                        />
                    </div>

                    <!-- Score + clock -->
                    <div class="flex flex-col items-center">
                        <p
                            v-if="started"
                            class="flex items-center gap-2 font-display leading-none font-black tabular-nums sm:gap-4"
                            :aria-label="`Placar: ${game.home_team.name} ${game.home_score}, ${game.away_team.name} ${game.away_score}`"
                        >
                            <span
                                :key="`h${game.home_score}`"
                                class="score-tick text-[clamp(3.5rem,14vw,7.5rem)]"
                                >{{ game.home_score }}</span
                            >
                            <span
                                class="text-[clamp(2rem,7vw,4rem)] text-chalk/35"
                                >–</span
                            >
                            <span
                                :key="`a${game.away_score}`"
                                class="score-tick text-[clamp(3.5rem,14vw,7.5rem)]"
                                >{{ game.away_score }}</span
                            >
                        </p>
                        <p
                            v-else
                            class="pt-3 text-center font-display text-[clamp(2.5rem,9vw,4.5rem)] leading-none font-black"
                        >
                            {{ formatKickoff(game.kickoff_at, 'time') }}
                        </p>

                        <div
                            class="mt-3 inline-flex items-center gap-2 rounded-md px-3 py-1 font-display text-lg font-bold sm:text-xl"
                            :class="
                                game.is_live
                                    ? 'bg-flood text-pitch-deep'
                                    : 'bg-white/10 text-chalk'
                            "
                        >
                            <span
                                v-if="
                                    game.is_live && game.status !== 'half_time'
                                "
                                class="live-dot size-2 rounded-full bg-card-red"
                            />
                            <span class="tabular-nums">{{
                                clock.label.value
                            }}</span>
                        </div>
                        <p class="mt-2 text-center text-sm text-chalk/65">
                            <template v-if="game.is_live">{{
                                game.status_label
                            }}</template>
                            <template v-else>{{
                                formatKickoff(
                                    game.kickoff_at,
                                    game.status === 'scheduled'
                                        ? 'day'
                                        : 'long',
                                )
                            }}</template>
                        </p>
                    </div>

                    <!-- Away -->
                    <div
                        class="flex flex-col items-center gap-3 text-center sm:flex-row sm:justify-start sm:text-left"
                    >
                        <TeamCrest
                            :team="game.away_team"
                            class="h-16 w-14 shrink-0 sm:h-24 sm:w-20"
                        />
                        <div class="min-w-0">
                            <p
                                class="font-display text-xl leading-tight font-extrabold sm:text-3xl lg:text-4xl"
                            >
                                {{ game.away_team.name }}
                            </p>
                            <ul
                                v-if="goals.away.length"
                                class="mt-2 hidden space-y-0.5 text-sm text-chalk/75 sm:block"
                            >
                                <li v-for="(line, i) in goals.away" :key="i">
                                    {{ line }}
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>

                <!-- Scorers on small screens -->
                <div
                    v-if="goals.home.length || goals.away.length"
                    class="mt-5 grid grid-cols-2 gap-4 border-t border-white/10 pt-4 text-sm text-chalk/75 sm:hidden"
                >
                    <ul class="space-y-0.5">
                        <li v-for="(line, i) in goals.home" :key="i">
                            {{ line }}
                        </li>
                    </ul>
                    <ul class="space-y-0.5 text-right">
                        <li v-for="(line, i) in goals.away" :key="i">
                            {{ line }}
                        </li>
                    </ul>
                </div>

                <p
                    v-if="game.referee"
                    class="mt-6 text-center text-sm text-chalk/55"
                >
                    Arbitragem de {{ game.referee }}
                </p>

                <ShareMatch
                    class="mt-6"
                    :game="game"
                    :clock-label="clock.label.value"
                />

                <GoalAlerts
                    v-if="pushKey && game.status !== 'finished'"
                    class="mt-4"
                    :game-id="game.id"
                    :public-key="pushKey"
                />
            </div>
        </section>

        <!-- Tabs (mobile only) -->
        <div
            class="sticky top-16 z-30 border-b border-white/[0.08] bg-pitch-deep/90 backdrop-blur lg:hidden"
        >
            <div
                role="tablist"
                aria-label="Seções da partida"
                class="mx-auto flex max-w-6xl [scrollbar-width:none] overflow-x-auto px-2 sm:px-4"
            >
                <button
                    v-for="t in tabs"
                    :id="`tab-${t.id}`"
                    :key="t.id"
                    type="button"
                    role="tab"
                    :aria-selected="tab === t.id"
                    :aria-controls="`panel-${t.id}`"
                    :tabindex="tab === t.id ? 0 : -1"
                    class="relative flex-1 shrink-0 px-3 py-3 text-sm font-semibold whitespace-nowrap transition-colors focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-flood"
                    :class="
                        tab === t.id
                            ? 'text-chalk'
                            : 'text-chalk/55 hover:text-chalk/80'
                    "
                    @click="tab = t.id"
                    @keydown.right.prevent="moveTab(1)"
                    @keydown.left.prevent="moveTab(-1)"
                >
                    {{ t.label }}
                    <span
                        v-if="tab === t.id"
                        class="absolute inset-x-4 bottom-0 h-0.5 rounded-full bg-flood"
                    />
                </button>
            </div>
        </div>

        <div
            class="mx-auto grid max-w-6xl gap-10 px-4 py-8 sm:px-6 lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)] lg:py-10"
        >
            <div
                id="panel-narracao"
                role="tabpanel"
                aria-labelledby="tab-narracao"
                class="lg:block"
                :class="{ hidden: tab !== 'narracao' }"
            >
                <h2
                    class="mb-4 hidden font-display text-2xl font-bold lg:block"
                >
                    Lance a lance
                </h2>
                <EventTimeline
                    :game="game"
                    :reactions="interactions.reactions"
                    :my-reactions="mine.reactions"
                    :emojis="reactionEmojis"
                    @react="react"
                />
            </div>

            <div class="space-y-10">
                <div
                    v-if="game.interactions_enabled"
                    id="panel-torcida"
                    role="tabpanel"
                    aria-labelledby="tab-torcida"
                    class="lg:block"
                    :class="{ hidden: tab !== 'torcida' }"
                >
                    <FanPolls
                        :game="game"
                        :interactions="interactions"
                        :mine="mine"
                        :error="fanError"
                        :busy="voting"
                        @winner="voteWinner"
                        @mvp="voteMvp"
                    />
                </div>
                <div
                    id="panel-escalacoes"
                    role="tabpanel"
                    aria-labelledby="tab-escalacoes"
                    class="lg:block"
                    :class="{ hidden: tab !== 'escalacoes' }"
                >
                    <h2
                        class="mb-4 hidden font-display text-2xl font-bold lg:block"
                    >
                        Escalações
                    </h2>
                    <PitchLineup :game="game" />
                </div>
                <div
                    v-if="game.show_stats"
                    id="panel-estatisticas"
                    role="tabpanel"
                    aria-labelledby="tab-estatisticas"
                    class="lg:block"
                    :class="{ hidden: tab !== 'estatisticas' }"
                >
                    <h2
                        class="mb-4 hidden font-display text-2xl font-bold lg:block"
                    >
                        Estatísticas
                    </h2>
                    <StatsBars :game="game" />
                </div>
                <div
                    v-if="standings"
                    id="panel-tabela"
                    role="tabpanel"
                    aria-labelledby="tab-tabela"
                    class="lg:block"
                    :class="{ hidden: tab !== 'tabela' }"
                >
                    <StandingsTable :standings="standings" />
                </div>
            </div>
        </div>
    </PublicShell>
</template>
