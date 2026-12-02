<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    Bell,
    ExternalLink,
    Eye,
    Monitor,
    RefreshCw,
    Smartphone,
    SmilePlus,
    Star,
    Trophy,
    Users,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import BarChart from '@/components/admin/analytics/BarChart.vue';
import type { BarPoint } from '@/components/admin/analytics/BarChart.vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { TIMEZONE } from '@/lib/match';
import { analytics } from '@/routes/admin';

type PageRow = {
    page: string;
    label: string;
    url: string | null;
    kind: 'game' | 'channel' | 'site';
};

type GameRow = {
    id: number;
    label: string;
    home: string | null;
    away: string | null;
    url: string | null;
    competition: string | null;
    channel: string | null;
    status: string | null;
    status_label: string | null;
    kickoff_at: string | null;
    views: number;
    visitors: number;
    online: number;
    winner: { home: number; draw: number; away: number };
    mvp: { total: number; top: { name: string; votes: number }[] };
    reactions: number;
    alerts: number;
};

type Stats = {
    generated_at: string;
    online_minutes: number;
    online: {
        now: number;
        peak_today: number;
        peak_today_at: string | null;
        pages: (PageRow & { online: number })[];
    };
    totals: Record<
        | 'views_today'
        | 'views_7d'
        | 'views_total'
        | 'visitors_today'
        | 'visitors_30d'
        | 'winner_votes_total'
        | 'winner_votes_today'
        | 'mvp_votes_total'
        | 'mvp_votes_today'
        | 'reactions_total'
        | 'reactions_today'
        | 'goal_alerts',
        number
    >;
    hourly: { hour: string; views: number; online: number }[];
    daily: { day: string; visitors: number; views: number }[];
    pages_today: (PageRow & { views: number; visitors: number })[];
    pages_all: (PageRow & { views: number; visitors: number })[];
    games: GameRow[];
    sources: { source: string; label: string; visitors: number }[];
    devices: { mobile: number; desktop: number };
    channels: {
        id: number;
        name: string;
        url: string;
        views_total: number;
        views_today: number;
        online: number;
    }[];
};

const props = defineProps<{ stats: Stats }>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Analytics', href: analytics() }] },
});

const number = new Intl.NumberFormat('pt-BR');
const n = (value: number) => number.format(value);
const pct = (part: number, total: number) =>
    total > 0 ? Math.round((part / total) * 100) : 0;

const time = (iso: string) =>
    new Intl.DateTimeFormat('pt-BR', {
        timeZone: TIMEZONE,
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(iso));
const hour = (iso: string) =>
    new Intl.DateTimeFormat('pt-BR', {
        timeZone: TIMEZONE,
        hour: '2-digit',
    }).format(new Date(iso)) + 'h';
const dayShort = (ymd: string) => {
    const [, m, d] = ymd.split('-');

    return `${d}/${m}`;
};
const dayLong = (ymd: string) =>
    new Intl.DateTimeFormat('pt-BR', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        timeZone: 'UTC',
    }).format(new Date(`${ymd}T12:00:00Z`));
const kickoff = (iso: string | null) =>
    iso
        ? new Intl.DateTimeFormat('pt-BR', {
              timeZone: TIMEZONE,
              day: '2-digit',
              month: '2-digit',
              hour: '2-digit',
              minute: '2-digit',
          }).format(new Date(iso))
        : '';

const refreshing = ref(false);
function refresh() {
    router.reload({
        only: ['stats'],
        onStart: () => (refreshing.value = true),
        onFinish: () => (refreshing.value = false),
    });
}

const hourlyPoints = computed<BarPoint[]>(() =>
    props.stats.hourly.map((h) => ({
        key: h.hour,
        tick: hour(h.hour),
        label: `${time(h.hour)} às ${time(new Date(new Date(h.hour).getTime() + 3_599_000).toISOString())}`,
        value: h.views,
        details: [`Pico online: ${n(h.online)}`],
    })),
);

const dailyPoints = computed<BarPoint[]>(() =>
    props.stats.daily.map((d) => ({
        key: d.day,
        tick: dayShort(d.day),
        label: dayLong(d.day),
        value: d.visitors,
        details: [`${n(d.views)} acessos`],
    })),
);

const t = computed(() => props.stats.totals);

const tiles = computed(() => [
    {
        icon: Eye,
        label: 'Acessos hoje',
        value: t.value.views_today,
        foot: `${n(t.value.views_7d)} em 7 dias · ${n(t.value.views_total)} no total`,
    },
    {
        icon: Users,
        label: 'Visitantes hoje',
        value: t.value.visitors_today,
        foot: `${n(t.value.visitors_30d)} pessoas diferentes em 30 dias`,
    },
    {
        icon: Trophy,
        label: 'Votos em "Quem vence?"',
        value: t.value.winner_votes_today,
        foot: `hoje · ${n(t.value.winner_votes_total)} no total`,
    },
    {
        icon: Star,
        label: 'Votos no craque do jogo',
        value: t.value.mvp_votes_today,
        foot: `hoje · ${n(t.value.mvp_votes_total)} no total`,
    },
    {
        icon: SmilePlus,
        label: 'Reações nos lances',
        value: t.value.reactions_today,
        foot: `hoje · ${n(t.value.reactions_total)} no total`,
    },
    {
        icon: Bell,
        label: 'Avisos de gol ativos',
        value: t.value.goal_alerts,
        foot: 'celulares inscritos para receber gols',
    },
]);

const pagesRange = ref<'today' | 'all'>('today');
const pages = computed(() =>
    pagesRange.value === 'today'
        ? props.stats.pages_today
        : props.stats.pages_all,
);
const pagesMax = computed(() =>
    Math.max(1, ...pages.value.map((p) => p.views)),
);

const onlineMax = computed(() =>
    Math.max(1, ...props.stats.online.pages.map((p) => p.online)),
);

const sourcesTotal = computed(() =>
    props.stats.sources.reduce((sum, s) => sum + s.visitors, 0),
);
const devicesTotal = computed(
    () => props.stats.devices.mobile + props.stats.devices.desktop,
);

const winnerTotal = (g: GameRow) =>
    g.winner.home + g.winner.draw + g.winner.away;
const winnerRows = (g: GameRow) => [
    { key: 'home', label: g.home ?? 'Mandante', votes: g.winner.home },
    { key: 'draw', label: 'Empate', votes: g.winner.draw },
    { key: 'away', label: g.away ?? 'Visitante', votes: g.winner.away },
];
</script>

<template>
    <Head title="Analytics" />

    <div class="mx-auto w-full max-w-7xl space-y-6 p-4 md:p-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <Heading
                title="Analytics"
                description="Quem está no site, o que está sendo visto e como a torcida participa. Os números se renovam a cada minuto."
            />
            <div class="flex items-center gap-3 text-xs text-muted-foreground">
                <span>Atualizado às {{ time(stats.generated_at) }}</span>
                <Button
                    size="sm"
                    variant="outline"
                    :disabled="refreshing"
                    @click="refresh"
                >
                    <RefreshCw
                        class="size-4"
                        :class="{ 'animate-spin': refreshing }"
                    />
                    Atualizar
                </Button>
            </div>
        </div>

        <!-- Headline numbers. -->
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div
                class="col-span-2 rounded-xl border bg-card p-4 lg:col-span-1 lg:row-span-2"
            >
                <p
                    class="flex items-center gap-2 text-sm font-medium text-muted-foreground"
                >
                    <span class="live-dot size-2 rounded-full bg-card-red" />
                    Online agora
                </p>
                <p
                    class="mt-2 font-display text-6xl leading-none font-black tabular-nums"
                >
                    {{ n(stats.online.now) }}
                </p>
                <p class="mt-2 text-xs text-muted-foreground">
                    {{
                        stats.online.now === 1
                            ? 'pessoa ativa'
                            : 'pessoas ativas'
                    }}
                    nos últimos {{ stats.online_minutes }} minutos
                </p>
                <p class="mt-4 border-t pt-3 text-sm">
                    Pico hoje:
                    <b class="tabular-nums">{{ n(stats.online.peak_today) }}</b>
                    <span
                        v-if="stats.online.peak_today_at"
                        class="text-muted-foreground"
                    >
                        às {{ time(stats.online.peak_today_at) }}</span
                    >
                </p>
            </div>
            <div
                v-for="tile in tiles"
                :key="tile.label"
                class="rounded-xl border bg-card p-4"
            >
                <p
                    class="flex items-center gap-2 text-sm font-medium text-muted-foreground"
                >
                    <component :is="tile.icon" class="size-4" />
                    {{ tile.label }}
                </p>
                <p class="mt-1 font-display text-3xl font-black tabular-nums">
                    {{ n(tile.value) }}
                </p>
                <p class="text-xs text-muted-foreground">{{ tile.foot }}</p>
            </div>
        </div>

        <div class="grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
            <!-- What is being watched right now. -->
            <section class="rounded-xl border bg-card p-4">
                <h2 class="font-semibold">Sendo visto agora</h2>
                <p class="mb-3 text-xs text-muted-foreground">
                    Pessoas em cada página nos últimos
                    {{ stats.online_minutes }} minutos.
                </p>
                <p
                    v-if="stats.online.pages.length === 0"
                    class="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground"
                >
                    Ninguém no site neste momento.
                </p>
                <ul v-else class="space-y-2.5">
                    <li v-for="row in stats.online.pages" :key="row.page">
                        <div
                            class="flex items-baseline justify-between gap-3 text-sm"
                        >
                            <a
                                v-if="row.url"
                                :href="row.url"
                                target="_blank"
                                rel="noopener"
                                class="truncate hover:underline"
                                >{{ row.label }}</a
                            >
                            <span v-else class="truncate">{{ row.label }}</span>
                            <b class="shrink-0 tabular-nums">{{
                                n(row.online)
                            }}</b>
                        </div>
                        <div class="mt-1 h-1.5 rounded-full bg-muted">
                            <div
                                class="h-full rounded-full bg-primary"
                                :style="{
                                    width: `${(row.online / onlineMax) * 100}%`,
                                }"
                            />
                        </div>
                    </li>
                </ul>
            </section>

            <section class="rounded-xl border bg-card p-4">
                <h2 class="font-semibold">Acessos nas últimas 24 horas</h2>
                <p class="mb-3 text-xs text-muted-foreground">
                    Páginas abertas por hora. Passe o mouse para ver o pico de
                    pessoas online.
                </p>
                <BarChart
                    :points="hourlyPoints"
                    unit="acessos"
                    :tick-every="3"
                />
            </section>
        </div>

        <section class="rounded-xl border bg-card p-4">
            <h2 class="font-semibold">Visitantes por dia</h2>
            <p class="mb-3 text-xs text-muted-foreground">
                Pessoas diferentes em cada dia, nos últimos 30 dias.
            </p>
            <BarChart
                :points="dailyPoints"
                unit="visitantes"
                :tick-every="5"
                :height="140"
            />
        </section>

        <!-- Matches. -->
        <section class="overflow-hidden rounded-xl border bg-card">
            <div class="p-4">
                <h2 class="font-semibold">Jogos</h2>
                <p class="text-xs text-muted-foreground">
                    Audiência, enquetes e participação da torcida em cada
                    partida. Os jogos com gente online aparecem primeiro.
                </p>
            </div>
            <p
                v-if="stats.games.length === 0"
                class="border-t p-6 text-center text-sm text-muted-foreground"
            >
                Nenhum jogo teve visitas ou votos ainda.
            </p>
            <div v-else class="overflow-x-auto border-t">
                <table class="w-full min-w-[960px] text-sm">
                    <thead
                        class="bg-muted/50 text-left text-xs text-muted-foreground"
                    >
                        <tr>
                            <th class="px-4 py-2 font-medium">Jogo</th>
                            <th class="px-3 py-2 text-right font-medium">
                                Online
                            </th>
                            <th class="px-3 py-2 text-right font-medium">
                                Acessos
                            </th>
                            <th class="px-3 py-2 text-right font-medium">
                                Pessoas
                            </th>
                            <th class="px-3 py-2 font-medium">Quem vence?</th>
                            <th class="px-3 py-2 font-medium">
                                Craque do jogo
                            </th>
                            <th class="px-3 py-2 text-right font-medium">
                                Reações
                            </th>
                            <th class="px-4 py-2 text-right font-medium">
                                Avisos
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="game in stats.games"
                            :key="game.id"
                            class="align-top"
                        >
                            <td class="px-4 py-3">
                                <a
                                    v-if="game.url"
                                    :href="game.url"
                                    target="_blank"
                                    rel="noopener"
                                    class="inline-flex items-center gap-1 font-semibold hover:underline"
                                >
                                    {{ game.label }}
                                    <ExternalLink class="size-3 opacity-60" />
                                </a>
                                <span v-else class="font-semibold">{{
                                    game.label
                                }}</span>
                                <span
                                    class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground"
                                >
                                    <Badge
                                        v-if="game.status_label"
                                        :variant="
                                            game.online ? 'default' : 'outline'
                                        "
                                        >{{ game.status_label }}</Badge
                                    >
                                    <span v-if="game.competition">{{
                                        game.competition
                                    }}</span>
                                    <span v-if="game.kickoff_at">{{
                                        kickoff(game.kickoff_at)
                                    }}</span>
                                    <span v-if="game.channel"
                                        >· Canal {{ game.channel }}</span
                                    >
                                </span>
                            </td>
                            <td class="px-3 py-3 text-right">
                                <span
                                    class="inline-flex items-center gap-1.5 font-semibold tabular-nums"
                                >
                                    <span
                                        v-if="game.online"
                                        class="live-dot size-1.5 rounded-full bg-card-red"
                                    />
                                    {{ n(game.online) }}
                                </span>
                            </td>
                            <td class="px-3 py-3 text-right tabular-nums">
                                {{ n(game.views) }}
                            </td>
                            <td class="px-3 py-3 text-right tabular-nums">
                                {{ n(game.visitors) }}
                            </td>
                            <td class="w-56 px-3 py-3">
                                <span
                                    v-if="winnerTotal(game) === 0"
                                    class="text-xs text-muted-foreground"
                                    >Sem votos</span
                                >
                                <div v-else class="space-y-1">
                                    <div
                                        v-for="option in winnerRows(game)"
                                        :key="option.key"
                                        class="grid grid-cols-[minmax(0,1fr)_2.5rem] items-center gap-x-2 text-xs"
                                    >
                                        <span class="truncate">{{
                                            option.label
                                        }}</span>
                                        <span
                                            class="text-right tabular-nums"
                                            :title="`${n(option.votes)} votos`"
                                            >{{
                                                pct(
                                                    option.votes,
                                                    winnerTotal(game),
                                                )
                                            }}%</span
                                        >
                                        <span
                                            class="col-span-2 h-1 rounded-full bg-muted"
                                        >
                                            <span
                                                class="block h-full rounded-full bg-primary"
                                                :style="{
                                                    width: `${pct(option.votes, winnerTotal(game))}%`,
                                                }"
                                            />
                                        </span>
                                    </div>
                                    <p class="text-xs text-muted-foreground">
                                        {{ n(winnerTotal(game)) }} votos
                                    </p>
                                </div>
                            </td>
                            <td class="w-52 px-3 py-3">
                                <span
                                    v-if="game.mvp.total === 0"
                                    class="text-xs text-muted-foreground"
                                    >Sem votos</span
                                >
                                <ol v-else class="space-y-0.5 text-xs">
                                    <li
                                        v-for="(player, i) in game.mvp.top"
                                        :key="player.name + i"
                                        class="flex justify-between gap-2"
                                        :class="{ 'font-semibold': i === 0 }"
                                    >
                                        <span class="truncate"
                                            >{{ i + 1 }}.
                                            {{ player.name }}</span
                                        >
                                        <span class="tabular-nums"
                                            >{{
                                                pct(
                                                    player.votes,
                                                    game.mvp.total,
                                                )
                                            }}%</span
                                        >
                                    </li>
                                    <li class="pt-0.5 text-muted-foreground">
                                        {{ n(game.mvp.total) }} votos
                                    </li>
                                </ol>
                            </td>
                            <td class="px-3 py-3 text-right tabular-nums">
                                {{ n(game.reactions) }}
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums">
                                {{ n(game.alerts) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <div class="grid gap-4 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
            <section class="rounded-xl border bg-card p-4">
                <div
                    class="mb-3 flex flex-wrap items-center justify-between gap-2"
                >
                    <h2 class="font-semibold">Páginas mais acessadas</h2>
                    <div
                        class="inline-flex rounded-md border p-0.5"
                        role="group"
                        aria-label="Período"
                    >
                        <Button
                            v-for="option in [
                                { value: 'today', label: 'Hoje' },
                                { value: 'all', label: 'Desde o início' },
                            ] as const"
                            :key="option.value"
                            size="sm"
                            class="h-7 px-2.5 text-xs"
                            :variant="
                                pagesRange === option.value
                                    ? 'default'
                                    : 'ghost'
                            "
                            :aria-pressed="pagesRange === option.value"
                            @click="pagesRange = option.value"
                        >
                            {{ option.label }}
                        </Button>
                    </div>
                </div>
                <p
                    v-if="pages.length === 0"
                    class="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground"
                >
                    Nenhum acesso
                    {{ pagesRange === 'today' ? 'hoje' : 'ainda' }}.
                </p>
                <table v-else class="w-full text-sm">
                    <thead class="text-left text-xs text-muted-foreground">
                        <tr>
                            <th class="pb-2 font-medium">Página</th>
                            <th class="w-24 pb-2 text-right font-medium">
                                Acessos
                            </th>
                            <th class="w-24 pb-2 text-right font-medium">
                                Pessoas
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in pages" :key="row.page">
                            <td class="py-1.5 pr-3">
                                <a
                                    v-if="row.url"
                                    :href="row.url"
                                    target="_blank"
                                    rel="noopener"
                                    class="block truncate hover:underline"
                                    >{{ row.label }}</a
                                >
                                <span v-else class="block truncate">{{
                                    row.label
                                }}</span>
                                <span
                                    class="mt-1 block h-1 rounded-full bg-muted"
                                >
                                    <span
                                        class="block h-full rounded-full bg-primary"
                                        :style="{
                                            width: `${(row.views / pagesMax) * 100}%`,
                                        }"
                                    />
                                </span>
                            </td>
                            <td class="py-1.5 text-right tabular-nums">
                                {{ n(row.views) }}
                            </td>
                            <td
                                class="py-1.5 text-right text-muted-foreground tabular-nums"
                            >
                                {{ n(row.visitors) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>

            <div class="space-y-4">
                <section class="rounded-xl border bg-card p-4">
                    <h2 class="font-semibold">De onde vêm</h2>
                    <p class="mb-3 text-xs text-muted-foreground">
                        Visitantes por origem, nos últimos 30 dias. Quem abre um
                        link pelo app do WhatsApp aparece como direto.
                    </p>
                    <p
                        v-if="stats.sources.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        Sem visitas ainda.
                    </p>
                    <ul v-else class="space-y-2">
                        <li v-for="s in stats.sources" :key="s.source">
                            <div class="flex justify-between gap-3 text-sm">
                                <span class="truncate">{{ s.label }}</span>
                                <span class="shrink-0 tabular-nums"
                                    >{{ n(s.visitors) }}
                                    <span class="text-muted-foreground"
                                        >({{
                                            pct(s.visitors, sourcesTotal)
                                        }}%)</span
                                    ></span
                                >
                            </div>
                            <div class="mt-1 h-1.5 rounded-full bg-muted">
                                <div
                                    class="h-full rounded-full bg-primary"
                                    :style="{
                                        width: `${pct(s.visitors, sourcesTotal)}%`,
                                    }"
                                />
                            </div>
                        </li>
                    </ul>
                </section>

                <section class="rounded-xl border bg-card p-4">
                    <h2 class="mb-3 font-semibold">Aparelhos</h2>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="rounded-lg bg-muted/50 p-3">
                            <p
                                class="flex items-center gap-1.5 text-xs text-muted-foreground"
                            >
                                <Smartphone class="size-3.5" /> Celular
                            </p>
                            <p
                                class="font-display text-2xl font-black tabular-nums"
                            >
                                {{ pct(stats.devices.mobile, devicesTotal) }}%
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ n(stats.devices.mobile) }} visitantes
                            </p>
                        </div>
                        <div class="rounded-lg bg-muted/50 p-3">
                            <p
                                class="flex items-center gap-1.5 text-xs text-muted-foreground"
                            >
                                <Monitor class="size-3.5" /> Computador
                            </p>
                            <p
                                class="font-display text-2xl font-black tabular-nums"
                            >
                                {{ pct(stats.devices.desktop, devicesTotal) }}%
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ n(stats.devices.desktop) }} visitantes
                            </p>
                        </div>
                    </div>
                </section>
            </div>
        </div>

        <section
            v-if="stats.channels.length"
            class="overflow-hidden rounded-xl border bg-card"
        >
            <h2 class="p-4 font-semibold">Canais</h2>
            <table class="w-full border-t text-sm">
                <thead
                    class="bg-muted/50 text-left text-xs text-muted-foreground"
                >
                    <tr>
                        <th class="px-4 py-2 font-medium">Canal</th>
                        <th class="px-3 py-2 text-right font-medium">Online</th>
                        <th class="px-3 py-2 text-right font-medium">
                            Acessos hoje
                        </th>
                        <th class="px-4 py-2 text-right font-medium">
                            Acessos no total
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr v-for="channel in stats.channels" :key="channel.id">
                        <td class="px-4 py-2">
                            <a
                                :href="channel.url"
                                target="_blank"
                                rel="noopener"
                                class="hover:underline"
                                >{{ channel.name }}</a
                            >
                        </td>
                        <td class="px-3 py-2 text-right tabular-nums">
                            {{ n(channel.online) }}
                        </td>
                        <td class="px-3 py-2 text-right tabular-nums">
                            {{ n(channel.views_today) }}
                        </td>
                        <td class="px-4 py-2 text-right tabular-nums">
                            {{ n(channel.views_total) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>

        <p class="text-xs text-muted-foreground">
            Contam só as páginas públicas, abertas por pessoas: robôs, prévias
            de link (WhatsApp, redes sociais) e quem está logado no painel ficam
            de fora. Nenhum dado pessoal é guardado, só um código anônimo por
            navegador.
        </p>
    </div>
</template>
