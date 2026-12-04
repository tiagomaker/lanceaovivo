<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { useEchoPublic } from '@laravel/echo-vue';
import { ChevronDown, Clock, ExternalLink, Pencil, Trash2 } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import ConfirmDelete from '@/components/admin/ConfirmDelete.vue';
import EventComposer from '@/components/admin/live/EventComposer.vue';
import FanPanel from '@/components/admin/live/FanPanel.vue';
import FeedPanel from '@/components/admin/live/FeedPanel.vue';
import LineupEditor from '@/components/admin/live/LineupEditor.vue';
import StatsEditor from '@/components/admin/live/StatsEditor.vue';
import InputError from '@/components/InputError.vue';
import ConnectionPill from '@/components/match/ConnectionPill.vue';
import TeamCrest from '@/components/match/TeamCrest.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useLiveFallback } from '@/composables/useLiveFallback';
import { useMatchClock } from '@/composables/useMatchClock';
import { eventMinute, formatKickoff, isGoal, matchUrl } from '@/lib/match';
import { index, live, status as statusRoute } from '@/routes/admin/games';
import { destroy as destroyEvent } from '@/routes/admin/games/events';
import type {
    EventTypeCode,
    FanInteractions,
    FeedOption,
    GameEvent,
    GameFeed,
    GamePayload,
    GoalAlerts,
    GameStatus,
    Option,
    Player,
    PositionCode,
    Side,
} from '@/types';

const props = defineProps<{
    game: GamePayload;
    rosters: Record<Side, Player[]>;
    eventTypes: Option<EventTypeCode>[];
    positions: Option<PositionCode>[];
    formations: string[];
    feed: GameFeed | null;
    feedOptions: Option<FeedOption>[];
    feedIntervals: number[];
    interactions: FanInteractions;
    goalAlerts: GoalAlerts;
}>();

const SOURCE_LABELS: Record<string, string> = {
    espn: 'ESPN',
    ge: 'ge',
    uol: 'UOL',
    terra: 'Terra',
};

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Jogos', href: index() },
            { title: 'Narração', href: '#' },
        ],
    },
});

const game = ref<GamePayload>(props.game);

watch(
    () => props.game,
    (value) => (game.value = value),
);

// Every change (ours or another narrator's) comes back over the socket.
useEchoPublic<{ game: GamePayload }>(
    `games.${props.game.id}`,
    '.game.updated',
    (e) => (game.value = e.game),
);
useLiveFallback(['game']);

const clock = useMatchClock(game);
const running = computed(
    () =>
        game.value.status === 'first_half' ||
        game.value.status === 'second_half',
);

const STATUS_LABELS: Record<GameStatus, string> = {
    scheduled: 'Pré-jogo',
    first_half: '1º tempo',
    half_time: 'Intervalo',
    second_half: '2º tempo',
    finished: 'Encerrado',
};

const NEXT: Partial<Record<GameStatus, { to: GameStatus; label: string }>> = {
    scheduled: { to: 'first_half', label: 'Iniciar partida' },
    first_half: { to: 'half_time', label: 'Fim do 1º tempo' },
    half_time: { to: 'second_half', label: 'Começar 2º tempo' },
    second_half: { to: 'finished', label: 'Encerrar partida' },
};

const next = computed(() => NEXT[game.value.status]);
const changing = ref(false);

function changeStatus(to: GameStatus, minute?: number) {
    router.put(
        statusRoute(game.value.id).url,
        { status: to, minute: minute ?? null },
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => (changing.value = true),
            onFinish: () => (changing.value = false),
            onSuccess: () => (clockOpen.value = false),
            onError: (e) => (clockError.value = e.minute ?? e.status ?? ''),
        },
    );
}

// Stadium clock correction.
const clockOpen = ref(false);
const clockMinute = ref<number | ''>('');
const clockError = ref('');

watch(clockOpen, (open) => {
    if (open) {
        clockMinute.value =
            clock.minute.value[0] + (clock.minute.value[1] ?? 0);
        clockError.value = '';
    }
});

const clockBounds = computed(() =>
    game.value.status === 'second_half'
        ? { min: 46, max: 130 }
        : { min: 1, max: 130 },
);

// Composer wiring.
const composer = ref<InstanceType<typeof EventComposer> | null>(null);
const composerAnchor = ref<HTMLElement | null>(null);
const editing = ref<GameEvent | null>(null);

function quick(type: EventTypeCode, side: Side) {
    composer.value?.preset(type, side);
    composerAnchor.value?.scrollIntoView({
        behavior: 'smooth',
        block: 'start',
    });
}

function startEdit(event: GameEvent) {
    editing.value = event;
    composerAnchor.value?.scrollIntoView({
        behavior: 'smooth',
        block: 'start',
    });
}

watch(
    () => game.value.events,
    (events) => {
        if (editing.value && !events.some((e) => e.id === editing.value?.id)) {
            editing.value = null;
        }
    },
);

const QUICK: { type: EventTypeCode; label: string; dot: string }[] = [
    { type: 'goal', label: 'Gol', dot: 'bg-turf' },
    { type: 'yellow_card', label: 'Amarelo', dot: 'bg-card-yellow' },
    { type: 'red_card', label: 'Vermelho', dot: 'bg-card-red' },
    { type: 'substitution', label: 'Troca', dot: 'bg-chalk/60' },
];

const sideOf = (event: GameEvent): Side | null =>
    event.team_id === game.value.home_team.id
        ? 'home'
        : event.team_id === game.value.away_team.id
          ? 'away'
          : null;

const TYPE_DOT: Partial<Record<EventTypeCode, string>> = {
    goal: 'bg-turf',
    penalty_goal: 'bg-turf',
    own_goal: 'bg-turf',
    yellow_card: 'bg-card-yellow',
    second_yellow: 'bg-card-yellow',
    red_card: 'bg-card-red',
    whistle: 'bg-foreground',
};
</script>

<template>
    <Head
        :title="`Narração: ${game.home_team.short_name} x ${game.away_team.short_name}`"
    />

    <div class="mx-auto w-full max-w-7xl space-y-6 p-4 md:p-6">
        <!-- Scoreboard: the one place the narrator looks before every lance. -->
        <section
            class="overflow-hidden rounded-2xl bg-pitch-deep text-chalk shadow-lg"
            aria-label="Placar e relógio"
        >
            <div class="pitch-stripes px-4 pt-4 pb-5 sm:px-6">
                <div
                    class="flex flex-wrap items-center justify-between gap-2 text-sm text-chalk/70"
                >
                    <span class="truncate">
                        {{ game.competition
                        }}<template v-if="game.round"
                            >, {{ game.round }}</template
                        >
                    </span>
                    <div class="flex items-center gap-2">
                        <ConnectionPill />
                        <a
                            :href="matchUrl(game)"
                            target="_blank"
                            rel="noopener"
                            class="inline-flex items-center gap-1.5 rounded-full px-2 py-1 text-xs text-chalk/80 hover:bg-white/10 hover:text-chalk focus-visible:ring-2 focus-visible:ring-flood focus-visible:outline-none"
                        >
                            <ExternalLink class="size-3.5" />
                            Página pública
                        </a>
                    </div>
                </div>

                <div
                    class="mt-4 grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-3 sm:gap-6"
                >
                    <div class="flex min-w-0 items-center justify-end gap-3">
                        <span
                            class="truncate text-right font-display text-xl font-extrabold sm:text-3xl"
                        >
                            <span class="sm:hidden">{{
                                game.home_team.short_name
                            }}</span>
                            <span class="hidden sm:inline">{{
                                game.home_team.name
                            }}</span>
                        </span>
                        <TeamCrest
                            :team="game.home_team"
                            class="h-12 w-10 shrink-0 sm:h-16 sm:w-14"
                        />
                    </div>

                    <div class="text-center">
                        <p
                            class="font-display text-5xl leading-none font-black tabular-nums sm:text-7xl"
                            aria-live="polite"
                        >
                            <span
                                :key="`h${game.home_score}`"
                                class="score-tick inline-block"
                                >{{ game.home_score }}</span
                            >
                            <span class="mx-1 text-chalk/40 sm:mx-2">–</span>
                            <span
                                :key="`a${game.away_score}`"
                                class="score-tick inline-block"
                                >{{ game.away_score }}</span
                            >
                        </p>
                    </div>

                    <div class="flex min-w-0 items-center gap-3">
                        <TeamCrest
                            :team="game.away_team"
                            class="h-12 w-10 shrink-0 sm:h-16 sm:w-14"
                        />
                        <span
                            class="truncate font-display text-xl font-extrabold sm:text-3xl"
                        >
                            <span class="sm:hidden">{{
                                game.away_team.short_name
                            }}</span>
                            <span class="hidden sm:inline">{{
                                game.away_team.name
                            }}</span>
                        </span>
                    </div>
                </div>

                <div class="mt-4 flex flex-col items-center gap-1">
                    <p
                        class="flex items-baseline gap-2 font-display text-3xl font-bold tabular-nums"
                    >
                        <span
                            v-if="running"
                            class="live-dot size-2.5 self-center rounded-full bg-card-red"
                            aria-hidden="true"
                        />
                        {{ clock.label.value }}
                        <span
                            v-if="running"
                            class="text-base font-semibold text-chalk/50"
                        >
                            :{{ String(clock.seconds.value).padStart(2, '0') }}
                        </span>
                    </p>
                    <p class="text-sm text-chalk/70">
                        <template v-if="game.status === 'scheduled'"
                            >Início previsto:
                            {{ formatKickoff(game.kickoff_at) }}</template
                        >
                        <template v-else>{{
                            STATUS_LABELS[game.status]
                        }}</template>
                    </p>
                </div>
            </div>

            <div
                class="flex flex-wrap items-center justify-center gap-2 border-t border-white/10 bg-black/20 px-4 py-3"
            >
                <Button
                    v-if="next"
                    size="lg"
                    class="bg-flood font-semibold text-pitch-deep hover:bg-flood/90"
                    :disabled="changing"
                    @click="changeStatus(next.to)"
                >
                    {{ next.label }}
                </Button>
                <p v-else class="px-2 text-sm text-chalk/70">
                    Partida encerrada. Ainda dá para corrigir lances e
                    estatísticas.
                </p>

                <Button
                    v-if="running"
                    variant="ghost"
                    class="text-chalk hover:bg-white/10 hover:text-chalk"
                    @click="clockOpen = true"
                >
                    <Clock class="size-4" />
                    Acertar relógio
                </Button>

                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <Button
                            variant="ghost"
                            class="text-chalk/80 hover:bg-white/10 hover:text-chalk"
                        >
                            Corrigir período
                            <ChevronDown class="size-4" />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="center" class="w-56">
                        <DropdownMenuLabel>Mudar para</DropdownMenuLabel>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem
                            v-for="(label, value) in STATUS_LABELS"
                            :key="value"
                            :disabled="value === game.status"
                            @select="changeStatus(value)"
                        >
                            {{ label }}
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </section>

        <!-- Quick lances: one tap sets type and team in the composer. -->
        <div class="grid gap-3 sm:grid-cols-2">
            <div
                v-for="side in ['home', 'away'] as const"
                :key="side"
                class="flex flex-wrap items-center gap-2 rounded-xl border bg-card p-3"
            >
                <TeamCrest
                    :team="game[`${side}_team`]"
                    class="h-6 w-5 shrink-0"
                />
                <span class="mr-auto text-sm font-semibold">{{
                    game[`${side}_team`].short_name
                }}</span>
                <Button
                    v-for="q in QUICK"
                    :key="q.type"
                    variant="outline"
                    size="sm"
                    @click="quick(q.type, side)"
                >
                    <span
                        class="size-2 rounded-full"
                        :class="q.dot"
                        aria-hidden="true"
                    />
                    {{ q.label }}
                </Button>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="space-y-6">
                <div ref="composerAnchor" class="scroll-mt-20">
                    <EventComposer
                        ref="composer"
                        :game="game"
                        :rosters="rosters"
                        :event-types="eventTypes"
                        :editing="editing"
                        @done="editing = null"
                    />
                </div>

                <section aria-labelledby="events-title">
                    <h2 id="events-title" class="mb-3 font-semibold">
                        Lances publicados
                        <span class="font-normal text-muted-foreground"
                            >({{ game.events.length }})</span
                        >
                    </h2>
                    <p
                        v-if="game.events.length === 0"
                        class="rounded-xl border border-dashed p-6 text-sm text-muted-foreground"
                    >
                        Nada narrado ainda. O primeiro lance aparece aqui e no
                        site ao mesmo tempo.
                    </p>
                    <ol
                        v-else
                        class="divide-y overflow-hidden rounded-xl border bg-card"
                    >
                        <li
                            v-for="event in game.events"
                            :key="event.id"
                            class="event-new grid grid-cols-[3.25rem_minmax(0,1fr)_auto] items-start gap-3 p-3 sm:p-4"
                            :class="[
                                isGoal(event) && 'bg-turf/5',
                                editing?.id === event.id && 'bg-primary/5',
                            ]"
                        >
                            <span
                                class="pt-0.5 text-right font-display text-lg font-bold tabular-nums"
                                >{{ eventMinute(event) }}</span
                            >
                            <div class="min-w-0">
                                <p
                                    class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground"
                                >
                                    <span
                                        class="inline-flex items-center gap-1.5 font-semibold text-foreground"
                                    >
                                        <span
                                            v-if="TYPE_DOT[event.type]"
                                            class="size-2 rounded-full"
                                            :class="TYPE_DOT[event.type]"
                                            aria-hidden="true"
                                        />
                                        {{ event.type_label }}
                                    </span>
                                    <span
                                        v-if="sideOf(event)"
                                        class="inline-flex items-center gap-1"
                                    >
                                        <TeamCrest
                                            :team="
                                                game[`${sideOf(event)!}_team`]
                                            "
                                            class="h-3.5 w-3"
                                        />
                                        {{
                                            game[`${sideOf(event)!}_team`]
                                                .short_name
                                        }}
                                    </span>
                                    <span
                                        v-if="event.source"
                                        class="rounded border px-1.5 py-px text-[0.625rem] font-medium tracking-wide uppercase"
                                        :title="
                                            event.locked
                                                ? 'Importado e editado por você: a fonte não altera mais este lance.'
                                                : 'Entrou pela narração automática.'
                                        "
                                    >
                                        {{
                                            SOURCE_LABELS[event.source] ??
                                            event.source
                                        }}<template v-if="event.locked">
                                            · editado</template
                                        >
                                    </span>
                                </p>
                                <p
                                    class="mt-1 text-sm leading-relaxed wrap-anywhere"
                                >
                                    {{ event.text }}
                                </p>
                            </div>
                            <div class="flex items-center gap-0.5">
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    class="size-8"
                                    :aria-label="`Editar lance de ${eventMinute(event)}`"
                                    @click="startEdit(event)"
                                >
                                    <Pencil class="size-4" />
                                </Button>
                                <ConfirmDelete
                                    title="Apagar este lance?"
                                    :description="
                                        isGoal(event)
                                            ? 'O gol sai da narração e o placar é recalculado na hora, aqui e no site.'
                                            : 'O lance sai da narração aqui e no site.'
                                    "
                                    confirm-label="Apagar lance"
                                    :href="
                                        destroyEvent({
                                            game: game.id,
                                            event: event.id,
                                        })
                                    "
                                >
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        class="size-8 text-muted-foreground hover:text-destructive"
                                        :aria-label="`Apagar lance de ${eventMinute(event)}`"
                                    >
                                        <Trash2 class="size-4" />
                                    </Button>
                                </ConfirmDelete>
                            </div>
                        </li>
                    </ol>
                </section>
            </div>

            <aside class="space-y-6">
                <FeedPanel
                    :game-id="game.id"
                    :feed="feed"
                    :options="feedOptions"
                    :intervals="feedIntervals"
                />
                <FanPanel
                    :game="game"
                    :interactions="interactions"
                    :goal-alerts="goalAlerts"
                />
                <StatsEditor :game="game" />
                <div class="rounded-xl border bg-card p-4 text-sm">
                    <h2 class="font-semibold">Ficha</h2>
                    <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-4 gap-y-2">
                        <dt class="text-muted-foreground">Estádio</dt>
                        <dd>{{ game.venue ?? 'A definir' }}</dd>
                        <dt class="text-muted-foreground">Árbitro</dt>
                        <dd>{{ game.referee ?? 'A definir' }}</dd>
                        <dt class="text-muted-foreground">Início</dt>
                        <dd>{{ formatKickoff(game.kickoff_at) }}</dd>
                    </dl>
                </div>
            </aside>
        </div>

        <section aria-labelledby="lineups-title" class="space-y-3">
            <div>
                <h2 id="lineups-title" class="font-semibold">Escalações</h2>
                <p class="text-sm text-muted-foreground">
                    Marque 11 titulares e o banco. Ao publicar, o campinho
                    aparece no site.
                </p>
            </div>
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <LineupEditor
                    v-for="side in ['home', 'away'] as const"
                    :key="side"
                    :game="game"
                    :side="side"
                    :roster="rosters[side]"
                    :formations="formations"
                    :positions="positions"
                />
            </div>
        </section>
    </div>

    <Dialog v-model:open="clockOpen">
        <DialogContent class="sm:max-w-sm">
            <form
                class="space-y-4"
                @submit.prevent="
                    clockMinute !== '' && changeStatus(game.status, clockMinute)
                "
            >
                <DialogHeader>
                    <DialogTitle>Acertar relógio</DialogTitle>
                    <DialogDescription
                        >Informe o minuto que o relógio do estádio mostra agora.
                        O site passa a contar a partir dele.</DialogDescription
                    >
                </DialogHeader>
                <div class="grid gap-2">
                    <Label for="clock-minute">Minuto atual</Label>
                    <Input
                        id="clock-minute"
                        v-model.number="clockMinute"
                        type="number"
                        inputmode="numeric"
                        :min="clockBounds.min"
                        :max="clockBounds.max"
                        required
                        autofocus
                    />
                    <InputError :message="clockError" />
                </div>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="secondary"
                            >Cancelar</Button
                        >
                    </DialogClose>
                    <Button type="submit" :disabled="changing">Acertar</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
