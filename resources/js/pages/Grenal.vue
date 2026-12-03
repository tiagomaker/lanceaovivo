<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    ExternalLink,
    Newspaper,
    Play,
    Radio,
    Tv,
    MonitorPlay,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import PublicShell from '@/components/match/PublicShell.vue';
import TeamCrest from '@/components/match/TeamCrest.vue';
import { formatKickoff, matchUrl, TIMEZONE } from '@/lib/match';
import type { GameSummary } from '@/types';

type Club = 'gremio' | 'inter' | 'both';

type Goal = {
    minute: number;
    extra: number | null;
    player: string | null;
    own_goal: boolean;
    penalty: boolean;
    side: 'home' | 'away';
};

type ClubMatch = GameSummary & { club_side: 'home' | 'away'; goals: Goal[] };

type TableRow = {
    rank: number;
    name: string;
    short_name: string;
    logo: string | null;
    played: number;
    wins: number;
    goal_diff: number;
    points: number;
    zone: { label: string; color: string } | null;
    club: 'gremio' | 'inter' | null;
};

type NewsItem = {
    title: string;
    url: string;
    source: string;
    club: Club;
    image: string | null;
    published_at: string;
};

type Video = {
    id: string;
    title: string;
    channel: string;
    club: Club;
    published_at: string;
    shorts: boolean;
};

type Program = {
    name: string;
    channel: string;
    kind:
        | 'tv_aberta'
        | 'tv_rs'
        | 'tv_fechada'
        | 'streaming'
        | 'radio'
        | 'youtube';
    region: 'nacional' | 'RS';
    start: string;
    end: string | null;
    url: string | null;
    note?: string | null;
};

type RadioStation = {
    name: string;
    frequency: string | null;
    url: string;
    note?: string | null;
};

const props = defineProps<{
    matches: { gremio: ClubMatch | null; inter: ClubMatch | null };
    table: { season: string | null; rows: TableRow[] } | null;
    media: {
        news: NewsItem[];
        videos: Video[];
        updated_at: string | null;
    };
    programs: Program[];
    radios: RadioStation[];
    relegated_at: string;
    today: string;
}>();

/* ---------- Clock (São Paulo time), for "ao vivo agora" and the counter ---------- */

const now = ref(Date.now());
let timer: ReturnType<typeof setInterval> | undefined;
onMounted(() => (timer = setInterval(() => (now.value = Date.now()), 30_000)));
onBeforeUnmount(() => clearInterval(timer));

const minutesNow = computed(() => {
    const parts = new Intl.DateTimeFormat('pt-BR', {
        timeZone: TIMEZONE,
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    }).formatToParts(new Date(now.value));
    const get = (t: string) =>
        Number(parts.find((p) => p.type === t)?.value ?? 0);

    return get('hour') * 60 + get('minute');
});

const toMinutes = (hhmm: string) => {
    const [h, m] = hhmm.split(':').map(Number);

    return h * 60 + m;
};

const daysInB = computed(() =>
    Math.max(
        1,
        Math.floor(
            (now.value - new Date(props.relegated_at).getTime()) / 86_400_000,
        ) + 1,
    ),
);

const todayLabel = computed(() =>
    new Intl.DateTimeFormat('pt-BR', {
        timeZone: TIMEZONE,
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    }).format(new Date(`${props.today}T12:00:00`)),
);

/* ---------- Matches and table ---------- */

function clubTeam(m: ClubMatch) {
    return m.club_side === 'home' ? m.home_team : m.away_team;
}

function opponent(m: ClubMatch) {
    return m.club_side === 'home' ? m.away_team : m.home_team;
}

function result(m: ClubMatch): 'win' | 'draw' | 'loss' {
    const mine = m.club_side === 'home' ? m.home_score : m.away_score;
    const theirs = m.club_side === 'home' ? m.away_score : m.home_score;

    return mine > theirs ? 'win' : mine === theirs ? 'draw' : 'loss';
}

function goalLabel(g: Goal) {
    const minute = g.extra ? `${g.minute}+${g.extra}'` : `${g.minute}'`;
    const who = g.player ?? 'Gol';
    const tag = g.own_goal ? ' (contra)' : g.penalty ? ' (pênalti)' : '';

    return `${who}${tag} ${minute}`;
}

const rows = computed(() => props.table?.rows ?? []);
const seasonYear = computed(
    () => props.table?.season?.match(/\d{4}/)?.[0] ?? '',
);
const gremioRow = computed(() => rows.value.find((r) => r.club === 'gremio'));
const interRow = computed(() => rows.value.find((r) => r.club === 'inter'));
const firstRelegated = computed(
    () => rows.value.find((r) => r.rank === 17)?.rank ?? 17,
);
const gap = computed(() =>
    gremioRow.value && interRow.value
        ? gremioRow.value.points - interRow.value.points
        : null,
);

const pts = (n: number) => `${n} ${n === 1 ? 'ponto' : 'pontos'}`;

/* ---------- Schedule ---------- */

const kindLabels: Record<Program['kind'], string> = {
    tv_aberta: 'TV aberta',
    tv_rs: 'TV no RS',
    tv_fechada: 'TV fechada',
    streaming: 'Streaming',
    radio: 'Rádio',
    youtube: 'YouTube',
};

type ScheduleFilter = 'all' | 'rs' | 'tv' | 'radio' | 'web';
const scheduleFilter = ref<ScheduleFilter>('all');
const scheduleFilters: { value: ScheduleFilter; label: string }[] = [
    { value: 'all', label: 'Tudo' },
    { value: 'rs', label: 'No RS' },
    { value: 'tv', label: 'TV' },
    { value: 'radio', label: 'Rádio' },
    { value: 'web', label: 'YouTube e streaming' },
];

function programEnd(p: Program) {
    const start = toMinutes(p.start);
    if (!p.end) return start + 60;
    const end = toMinutes(p.end);

    // A show that goes past midnight (22:00–01:00) ends the next day.
    return end <= start ? end + 24 * 60 : end;
}

function programState(p: Program): 'live' | 'next' | 'done' {
    const start = toMinutes(p.start);
    const end = programEnd(p);

    return minutesNow.value >= end
        ? 'done'
        : minutesNow.value >= start
          ? 'live'
          : 'next';
}

// Shows that already ended stay folded away unless asked for.
const showPast = ref(false);
const pastCount = computed(
    () => props.programs.filter((p) => programState(p) === 'done').length,
);

const visiblePrograms = computed(() =>
    props.programs.filter((p) => {
        if (!showPast.value && programState(p) === 'done') return false;

        switch (scheduleFilter.value) {
            case 'rs':
                return p.region === 'RS';
            case 'tv':
                return ['tv_aberta', 'tv_rs', 'tv_fechada'].includes(p.kind);
            case 'radio':
                return p.kind === 'radio';
            case 'web':
                return ['youtube', 'streaming'].includes(p.kind);
            default:
                return true;
        }
    }),
);

const liveCount = computed(
    () => props.programs.filter((p) => programState(p) === 'live').length,
);

/* ---------- News and videos ---------- */

type ClubFilter = 'gremio' | 'inter' | 'both' | 'all';
const clubFilters: { value: ClubFilter; label: string }[] = [
    { value: 'gremio', label: 'Grêmio' },
    { value: 'inter', label: 'Inter' },
    { value: 'both', label: 'Grenal' },
    { value: 'all', label: 'Tudo' },
];

const newsFilter = ref<ClubFilter>('gremio');
const newsLimit = ref(12);
const filteredNews = computed(() =>
    props.media.news.filter(
        (n) =>
            newsFilter.value === 'all' ||
            n.club === newsFilter.value ||
            (newsFilter.value !== 'both' && n.club === 'both'),
    ),
);

const videoFilter = ref<ClubFilter>('gremio');
const videoLimit = ref(8);
const filteredVideos = computed(() =>
    props.media.videos.filter(
        (v) =>
            videoFilter.value === 'all' ||
            v.club === videoFilter.value ||
            (videoFilter.value !== 'both' && v.club === 'both'),
    ),
);
const playing = ref<string | null>(null);

function count(filter: ClubFilter, items: { club: Club }[]) {
    return items.filter(
        (i) =>
            filter === 'all' ||
            i.club === filter ||
            (filter !== 'both' && i.club === 'both'),
    ).length;
}

const relative = new Intl.RelativeTimeFormat('pt-BR', { numeric: 'auto' });
function ago(iso: string) {
    const minutes = Math.round((new Date(iso).getTime() - now.value) / 60_000);
    if (Math.abs(minutes) < 60) return relative.format(minutes, 'minute');
    const hours = Math.round(minutes / 60);
    if (Math.abs(hours) < 24) return relative.format(hours, 'hour');

    return relative.format(Math.round(hours / 24), 'day');
}

/* ---------- Satire (marked as such on the page) ---------- */

const survivalTips = [
    {
        title: 'A Série B também passa na TV',
        text: 'Juramos. Às vezes até em canal que você conhece.',
    },
    {
        title: 'Conheça o Brasil',
        text: 'Viagens de ônibus para cidades que você só via no mapa do tempo. Leve travesseiro.',
    },
    {
        title: 'Evite o grupo da família',
        text: 'Aquele tio gremista está digitando desde ontem às 23h.',
    },
    {
        title: 'Treine a frase',
        text: '"Ano que vem a gente volta." Repita até acreditar. Funciona melhor em voz baixa.',
    },
    {
        title: 'Olhe o lado bom',
        text: 'Em 2027 não tem Grenal no Brasileirão. Tem gente que vai chamar isso de paz.',
    },
];

const classifieds = [
    'Vende-se: planejamento para a Libertadores 2027. Nunca usado. Motivo: mudança de divisão.',
    'Procura-se: os pontos que faltaram. Recompensa a combinar no Beira-Rio.',
    'Troco: calculadora de rebaixamento (pouco usada, só no segundo turno) por uma que dê outro resultado.',
    'Aluga-se: camarote com vista para o Guaíba e para a Série B.',
];

const dictionary = [
    {
        word: 'Fica',
        meaning:
            'v. intr. O que o Grêmio fez na Série A. Ex.: "O Tricolor fica."',
    },
    {
        word: 'Cai',
        meaning: 'v. intr. O contrário de fica. Ex.: consultar o vizinho.',
    },
    {
        word: 'Série B',
        meaning: 's. f. Destino colorado em 2027. Sin.: "a segundona".',
    },
];
</script>

<template>
    <Head title="Grenal: o Grêmio fica, o Inter cai" />

    <PublicShell>
        <!-- Hero -->
        <section class="relative overflow-hidden border-b border-white/10">
            <div
                aria-hidden="true"
                class="absolute inset-0 bg-[repeating-linear-gradient(90deg,#0b0b0b_0_64px,#0d80bf_64px_128px,#0b0b0b_128px_192px,#f5f7fa_192px_200px)] opacity-[0.16]"
            />
            <div
                aria-hidden="true"
                class="absolute inset-0 bg-gradient-to-b from-pitch-deep/40 via-pitch-deep/80 to-pitch-deep"
            />
            <div
                class="relative mx-auto max-w-6xl px-4 pt-10 pb-12 sm:px-6 sm:pt-16 sm:pb-16"
            >
                <p
                    class="text-xs font-semibold tracking-[0.2em] text-sky-300 uppercase"
                >
                    Especial Grenal · Brasileirão {{ seasonYear }} · última
                    rodada
                </p>
                <h1
                    class="mt-3 max-w-4xl font-display text-5xl leading-[0.95] font-black tracking-tight uppercase sm:text-7xl"
                >
                    O Grêmio <span class="text-sky-400">fica.</span><br />
                    O Inter <span class="text-red-500">cai.</span>
                </h1>
                <p class="mt-5 max-w-2xl text-lg text-chalk/80">
                    <template v-if="matches.gremio && matches.inter">
                        Na última rodada, o Tricolor venceu o
                        {{ opponent(matches.gremio).name }} por
                        {{ matches.gremio.home_score }} a
                        {{ matches.gremio.away_score }} e segue na Série A. O
                        Colorado perdeu para o
                        {{ opponent(matches.inter).name }} e vai jogar a Série B
                        em 2027.
                    </template>
                    <template v-else>
                        O Tricolor segue na Série A. O Colorado vai jogar a
                        Série B em 2027.
                    </template>
                    Aqui tem tudo da dupla: jogos, tabela, notícias, vídeos,
                    rádios e a grade de hoje. Contado do lado azul.
                </p>

                <div class="mt-8 flex flex-wrap items-center gap-3">
                    <span
                        class="inline-flex items-center gap-2 rounded-full border border-red-500/40 bg-red-500/10 px-4 py-2 text-sm font-semibold text-red-200"
                    >
                        <span
                            class="size-2 animate-pulse rounded-full bg-red-500"
                        />
                        Inter na Série B: dia {{ daysInB }}
                    </span>
                    <span
                        class="inline-flex items-center gap-2 rounded-full border border-sky-400/40 bg-sky-400/10 px-4 py-2 text-sm font-semibold text-sky-100"
                    >
                        Grêmio na Série A 2027 ✓
                    </span>
                    <span
                        v-if="gap !== null"
                        class="inline-flex items-center rounded-full border border-white/15 px-4 py-2 text-sm text-chalk/80"
                    >
                        {{ pts(gap) }} separaram os dois
                    </span>
                </div>

                <nav
                    aria-label="Seções da página"
                    class="mt-8 flex flex-wrap gap-2 text-sm"
                >
                    <a
                        v-for="s in [
                            ['#rodada', 'A rodada'],
                            ['#tabela', 'Tabela'],
                            ['#zoeira', 'Zoeira'],
                            ['#grade', 'Grade de hoje'],
                            ['#noticias', 'Notícias'],
                            ['#videos', 'Vídeos'],
                            ['#radios', 'Rádios'],
                        ]"
                        :key="s[0]"
                        :href="s[0]"
                        class="rounded-md bg-white/[0.06] px-3 py-1.5 text-chalk/85 transition-colors hover:bg-white/10 hover:text-chalk focus-visible:outline-2 focus-visible:outline-flood"
                        >{{ s[1] }}</a
                    >
                </nav>
            </div>
        </section>

        <div class="mx-auto max-w-6xl space-y-16 px-4 py-12 sm:px-6">
            <!-- The round -->
            <section id="rodada" aria-labelledby="rodada-title">
                <h2
                    id="rodada-title"
                    class="font-display text-3xl font-black tracking-tight uppercase sm:text-4xl"
                >
                    A rodada da dupla
                </h2>
                <div class="mt-6 grid gap-4 md:grid-cols-2">
                    <template
                        v-for="key in ['gremio', 'inter'] as const"
                        :key="key"
                    >
                        <article
                            v-if="matches[key]"
                            :class="[
                                'flex min-w-0 flex-col rounded-2xl border p-5 sm:p-6',
                                key === 'gremio'
                                    ? 'border-sky-400/30 bg-sky-500/[0.07]'
                                    : 'border-red-500/25 bg-red-500/[0.05]',
                            ]"
                        >
                            <p
                                :class="[
                                    'text-xs font-bold tracking-[0.18em] uppercase',
                                    key === 'gremio'
                                        ? 'text-sky-300'
                                        : 'text-red-300',
                                ]"
                            >
                                {{
                                    key === 'gremio'
                                        ? result(matches[key]!) === 'win'
                                            ? 'Venceu e fica na Série A'
                                            : 'Fica na Série A'
                                        : result(matches[key]!) === 'loss'
                                          ? 'Perdeu e cai para a Série B'
                                          : 'Cai para a Série B'
                                }}
                            </p>
                            <div class="mt-4 flex items-center gap-3 sm:gap-4">
                                <div
                                    class="flex min-w-0 flex-1 items-center gap-2"
                                >
                                    <TeamCrest
                                        :team="matches[key]!.home_team"
                                        class="size-10 shrink-0 sm:size-12"
                                    />
                                    <span class="truncate font-semibold">{{
                                        matches[key]!.home_team.name
                                    }}</span>
                                </div>
                                <span
                                    class="font-display text-4xl font-black tabular-nums sm:text-5xl"
                                    >{{ matches[key]!.home_score
                                    }}<span class="mx-1 text-chalk/40">×</span
                                    >{{ matches[key]!.away_score }}</span
                                >
                                <div
                                    class="flex min-w-0 flex-1 items-center justify-end gap-2 text-right"
                                >
                                    <span class="truncate font-semibold">{{
                                        matches[key]!.away_team.name
                                    }}</span>
                                    <TeamCrest
                                        :team="matches[key]!.away_team"
                                        class="size-10 shrink-0 sm:size-12"
                                    />
                                </div>
                            </div>
                            <div
                                v-if="matches[key]!.goals.length"
                                class="mt-4 grid grid-cols-2 gap-x-4 text-sm text-chalk/75"
                            >
                                <ul
                                    v-for="side in ['home', 'away'] as const"
                                    :key="side"
                                    :class="[
                                        'space-y-1',
                                        side === 'away' && 'text-right',
                                    ]"
                                    :aria-label="`Gols do ${side === 'home' ? matches[key]!.home_team.name : matches[key]!.away_team.name}`"
                                >
                                    <li
                                        v-for="(g, i) in matches[
                                            key
                                        ]!.goals.filter((g) => g.side === side)"
                                        :key="i"
                                    >
                                        ⚽ {{ goalLabel(g) }}
                                    </li>
                                </ul>
                            </div>
                            <p class="mt-4 text-sm text-chalk/60">
                                {{ matches[key]!.competition }}
                                <template v-if="matches[key]!.venue">
                                    · {{ matches[key]!.venue }}</template
                                >
                                ·
                                {{ formatKickoff(matches[key]!.kickoff_at) }}
                            </p>
                            <Link
                                :href="matchUrl(matches[key]!)"
                                class="mt-5 inline-flex items-center gap-1.5 self-start rounded-md bg-white/10 px-3 py-2 text-sm font-semibold transition-colors hover:bg-white/15 focus-visible:outline-2 focus-visible:outline-flood"
                            >
                                Ver o jogo lance a lance
                                <ArrowRight class="size-4" />
                            </Link>
                        </article>
                    </template>
                </div>
                <p
                    v-if="!matches.gremio && !matches.inter"
                    class="mt-4 text-chalk/60"
                >
                    Os jogos da dupla aparecem aqui assim que forem importados.
                </p>
            </section>

            <!-- Table -->
            <section
                v-if="rows.length"
                id="tabela"
                aria-labelledby="tabela-title"
            >
                <h2
                    id="tabela-title"
                    class="font-display text-3xl font-black tracking-tight uppercase sm:text-4xl"
                >
                    A tabela que conta a história
                </h2>
                <p class="mt-2 text-chalk/70">
                    Parte de baixo da classificação final da Série A.
                    <template v-if="gremioRow && interRow">
                        Grêmio em {{ gremioRow.rank }}º com
                        {{ pts(gremioRow.points) }}, Inter em
                        {{ interRow.rank }}º com {{ pts(interRow.points) }}.
                    </template>
                </p>
                <div
                    class="mt-6 overflow-x-auto rounded-2xl border border-white/10"
                >
                    <table class="w-full text-sm">
                        <thead class="bg-white/[0.04] text-chalk/60">
                            <tr>
                                <th
                                    scope="col"
                                    class="w-12 px-3 py-2 text-left font-medium"
                                >
                                    #
                                </th>
                                <th
                                    scope="col"
                                    class="px-3 py-2 text-left font-medium"
                                >
                                    Time
                                </th>
                                <th
                                    scope="col"
                                    class="hidden px-3 py-2 text-right font-medium sm:table-cell"
                                >
                                    J
                                </th>
                                <th
                                    scope="col"
                                    class="hidden px-3 py-2 text-right font-medium sm:table-cell"
                                >
                                    V
                                </th>
                                <th
                                    scope="col"
                                    class="hidden px-3 py-2 text-right font-medium sm:table-cell"
                                >
                                    SG
                                </th>
                                <th
                                    scope="col"
                                    class="px-3 py-2 text-right font-medium"
                                >
                                    Pts
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <template v-for="row in rows" :key="row.rank">
                                <tr v-if="row.rank === firstRelegated">
                                    <td colspan="6" class="px-3 py-1.5">
                                        <div
                                            class="flex items-center gap-2 text-xs font-bold tracking-[0.18em] text-red-300 uppercase"
                                        >
                                            <span
                                                class="h-px flex-1 bg-red-500/50"
                                            />
                                            Linha do rebaixamento
                                            <span
                                                class="h-px flex-1 bg-red-500/50"
                                            />
                                        </div>
                                    </td>
                                </tr>
                                <tr
                                    :class="[
                                        'border-t border-white/[0.06]',
                                        row.club === 'gremio' &&
                                            'bg-sky-500/15 font-semibold',
                                        row.club === 'inter' &&
                                            'bg-red-500/10 font-semibold',
                                    ]"
                                >
                                    <td class="px-3 py-2.5 tabular-nums">
                                        <span
                                            class="inline-flex items-center gap-2"
                                        >
                                            <span
                                                class="h-4 w-1 rounded-full"
                                                :style="{
                                                    background:
                                                        row.zone?.color ??
                                                        'transparent',
                                                }"
                                                :title="row.zone?.label"
                                            />
                                            {{ row.rank }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-2.5">
                                        <span class="flex items-center gap-2">
                                            <img
                                                v-if="row.logo"
                                                :src="row.logo"
                                                alt=""
                                                class="size-5 object-contain"
                                                loading="lazy"
                                            />
                                            {{ row.name }}
                                            <span
                                                v-if="row.club === 'gremio'"
                                                class="rounded bg-sky-400/20 px-1.5 py-0.5 text-[11px] font-bold tracking-wide text-sky-200 uppercase"
                                                >Fica</span
                                            >
                                            <span
                                                v-else-if="row.club === 'inter'"
                                                class="rounded bg-red-500/20 px-1.5 py-0.5 text-[11px] font-bold tracking-wide text-red-200 uppercase"
                                                >Tchau</span
                                            >
                                        </span>
                                    </td>
                                    <td
                                        class="hidden px-3 py-2.5 text-right tabular-nums sm:table-cell"
                                    >
                                        {{ row.played }}
                                    </td>
                                    <td
                                        class="hidden px-3 py-2.5 text-right tabular-nums sm:table-cell"
                                    >
                                        {{ row.wins }}
                                    </td>
                                    <td
                                        class="hidden px-3 py-2.5 text-right tabular-nums sm:table-cell"
                                    >
                                        {{ row.goal_diff > 0 ? '+' : ''
                                        }}{{ row.goal_diff }}
                                    </td>
                                    <td
                                        class="px-3 py-2.5 text-right font-semibold tabular-nums"
                                    >
                                        {{ row.points }}
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
                <p class="mt-2 text-xs text-chalk/50">
                    Classificação: ESPN. J jogos, V vitórias, SG saldo de gols.
                </p>
            </section>

            <!-- Satire -->
            <section id="zoeira" aria-labelledby="zoeira-title">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <h2
                        id="zoeira-title"
                        class="font-display text-3xl font-black tracking-tight uppercase sm:text-4xl"
                    >
                        Zoeira da casa
                    </h2>
                    <p
                        class="rounded-md bg-flood/15 px-3 py-1 text-xs font-semibold text-flood"
                    >
                        Sátira. Nenhum colorado se feriu nesta seção. Talvez o
                        orgulho.
                    </p>
                </div>

                <div class="mt-6 grid gap-4 lg:grid-cols-3">
                    <article
                        class="rounded-2xl border border-white/10 bg-white/[0.03] p-5 lg:col-span-2"
                    >
                        <h3 class="text-lg font-bold">
                            Guia de sobrevivência do colorado na Série B
                        </h3>
                        <ol class="mt-4 space-y-3">
                            <li
                                v-for="(tip, i) in survivalTips"
                                :key="tip.title"
                                class="flex gap-3"
                            >
                                <span
                                    class="flex size-7 shrink-0 items-center justify-center rounded-full bg-red-500/20 text-sm font-bold text-red-200"
                                    >{{ i + 1 }}</span
                                >
                                <span>
                                    <span class="font-semibold">{{
                                        tip.title
                                    }}</span>
                                    <span class="block text-sm text-chalk/70">{{
                                        tip.text
                                    }}</span>
                                </span>
                            </li>
                        </ol>
                    </article>

                    <article
                        class="rounded-2xl border border-sky-400/25 bg-sky-500/[0.06] p-5"
                    >
                        <h3 class="text-lg font-bold">
                            Números que não mentem
                        </h3>
                        <dl
                            v-if="gremioRow && interRow"
                            class="mt-4 grid grid-cols-2 gap-3"
                        >
                            <div class="rounded-xl bg-black/20 p-3">
                                <dt class="text-xs text-chalk/60">Grêmio</dt>
                                <dd
                                    class="font-display text-3xl font-black text-sky-300"
                                >
                                    {{ gremioRow.points }}
                                    <span class="text-sm font-semibold"
                                        >pts</span
                                    >
                                </dd>
                                <dd class="text-xs text-chalk/60">
                                    {{ gremioRow.rank }}º · Série A 2027
                                </dd>
                            </div>
                            <div class="rounded-xl bg-black/20 p-3">
                                <dt class="text-xs text-chalk/60">Inter</dt>
                                <dd
                                    class="font-display text-3xl font-black text-red-400"
                                >
                                    {{ interRow.points }}
                                    <span class="text-sm font-semibold"
                                        >pts</span
                                    >
                                </dd>
                                <dd class="text-xs text-chalk/60">
                                    {{ interRow.rank }}º · Série B 2027
                                </dd>
                            </div>
                            <div
                                class="col-span-2 rounded-xl bg-black/20 p-3 text-sm"
                            >
                                {{ interRow.wins }} vitórias em
                                {{ interRow.played }} jogos. A diferença para o
                                vizinho foi de {{ pts(gap ?? 0) }}: basicamente
                                um jogo. Aquele jogo.
                            </div>
                        </dl>
                        <p v-else class="mt-4 text-sm text-chalk/70">
                            A tabela volta já.
                        </p>
                    </article>

                    <article
                        class="rounded-2xl border border-white/10 bg-white/[0.03] p-5"
                    >
                        <h3 class="text-lg font-bold">
                            Classificados do Beira-Rio
                        </h3>
                        <ul class="mt-4 space-y-3 text-sm">
                            <li
                                v-for="ad in classifieds"
                                :key="ad"
                                class="rounded-lg border border-dashed border-white/15 p-3 text-chalk/80"
                            >
                                {{ ad }}
                            </li>
                        </ul>
                    </article>

                    <article
                        class="rounded-2xl border border-white/10 bg-white/[0.03] p-5 lg:col-span-2"
                    >
                        <h3 class="text-lg font-bold">
                            Dicionário Grenal 2027
                        </h3>
                        <dl class="mt-4 grid gap-3 sm:grid-cols-3">
                            <div
                                v-for="d in dictionary"
                                :key="d.word"
                                class="rounded-xl bg-black/20 p-3"
                            >
                                <dt
                                    class="font-display text-2xl font-black uppercase"
                                >
                                    {{ d.word }}
                                </dt>
                                <dd class="mt-1 text-sm text-chalk/75">
                                    {{ d.meaning }}
                                </dd>
                            </div>
                        </dl>
                    </article>
                </div>
            </section>

            <!-- Today's schedule -->
            <section id="grade" aria-labelledby="grade-title">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h2
                            id="grade-title"
                            class="font-display text-3xl font-black tracking-tight uppercase sm:text-4xl"
                        >
                            Grade de hoje
                        </h2>
                        <p class="mt-1 text-chalk/70">
                            Programas que falam de futebol {{ todayLabel }}, no
                            horário de Brasília.
                            <template v-if="liveCount">
                                {{ liveCount }} no ar agora.
                            </template>
                        </p>
                    </div>
                    <div
                        class="flex flex-wrap gap-1.5"
                        role="group"
                        aria-label="Filtrar a grade"
                    >
                        <button
                            v-for="f in scheduleFilters"
                            :key="f.value"
                            type="button"
                            :aria-pressed="scheduleFilter === f.value"
                            class="rounded-md bg-white/[0.06] px-3 py-1.5 text-sm text-chalk/80 transition-colors hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-flood aria-pressed:bg-sky-500 aria-pressed:font-semibold aria-pressed:text-white"
                            @click="scheduleFilter = f.value"
                        >
                            {{ f.label }}
                        </button>
                    </div>
                </div>

                <ol
                    v-if="visiblePrograms.length"
                    class="mt-6 divide-y divide-white/[0.06] overflow-hidden rounded-2xl border border-white/10"
                >
                    <li
                        v-for="p in visiblePrograms"
                        :key="`${p.start}-${p.name}-${p.channel}`"
                        :class="[
                            'flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3',
                            programState(p) === 'live' && 'bg-sky-500/10',
                            programState(p) === 'done' && 'opacity-55',
                        ]"
                    >
                        <span
                            class="w-24 shrink-0 font-display text-xl font-black tabular-nums"
                        >
                            {{ p.start
                            }}<span
                                v-if="p.end"
                                class="text-sm font-semibold text-chalk/50"
                            >
                                –{{ p.end }}</span
                            >
                        </span>
                        <span class="min-w-0 flex-1 basis-48">
                            <span class="font-semibold">{{ p.name }}</span>
                            <span class="block text-sm text-chalk/65">
                                {{ p.channel }} · {{ kindLabels[p.kind]
                                }}<template v-if="p.region === 'RS'">
                                    · RS</template
                                ><template v-if="p.note">
                                    · {{ p.note }}</template
                                >
                            </span>
                        </span>
                        <span
                            v-if="programState(p) === 'live'"
                            class="inline-flex items-center gap-1.5 rounded-full bg-red-500 px-2.5 py-0.5 text-xs font-bold text-white uppercase"
                        >
                            <span
                                class="size-1.5 animate-pulse rounded-full bg-white"
                            />
                            No ar
                        </span>
                        <span
                            v-else-if="programState(p) === 'done'"
                            class="text-xs text-chalk/50"
                            >Já foi</span
                        >
                        <a
                            v-if="p.url"
                            :href="p.url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-sm text-sky-300 hover:bg-white/5 hover:text-sky-200 focus-visible:outline-2 focus-visible:outline-flood"
                        >
                            <component
                                :is="
                                    p.kind === 'radio'
                                        ? Radio
                                        : p.kind === 'youtube'
                                          ? MonitorPlay
                                          : Tv
                                "
                                class="size-4"
                            />
                            {{ p.kind === 'radio' ? 'Ouvir' : 'Assistir' }}
                            <span class="sr-only">{{ p.name }}</span>
                        </a>
                    </li>
                </ol>
                <p v-else class="mt-6 text-chalk/60">
                    Nenhum programa nesse filtro
                    {{ showPast ? 'hoje' : 'até o fim do dia' }}.
                </p>
                <button
                    v-if="pastCount"
                    type="button"
                    class="mt-3 rounded-md bg-white/[0.06] px-4 py-2 text-sm font-semibold hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-flood"
                    :aria-expanded="showPast"
                    @click="showPast = !showPast"
                >
                    {{
                        showPast
                            ? 'Esconder os que já passaram'
                            : `Mostrar os ${pastCount} que já passaram`
                    }}
                </button>
                <p class="mt-2 text-xs text-chalk/50">
                    Horários das grades oficiais das emissoras. Jogos ao vivo e
                    edições especiais podem mudar a programação.
                </p>
            </section>

            <!-- News -->
            <section id="noticias" aria-labelledby="noticias-title">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <h2
                        id="noticias-title"
                        class="font-display text-3xl font-black tracking-tight uppercase sm:text-4xl"
                    >
                        Notícias
                    </h2>
                    <div
                        class="flex flex-wrap gap-1.5"
                        role="group"
                        aria-label="Filtrar notícias"
                    >
                        <button
                            v-for="f in clubFilters"
                            :key="f.value"
                            type="button"
                            :aria-pressed="newsFilter === f.value"
                            class="rounded-md bg-white/[0.06] px-3 py-1.5 text-sm text-chalk/80 transition-colors hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-flood aria-pressed:bg-sky-500 aria-pressed:font-semibold aria-pressed:text-white"
                            @click="
                                newsFilter = f.value;
                                newsLimit = 12;
                            "
                        >
                            {{ f.label }}
                            <span class="text-xs opacity-70">{{
                                count(f.value, media.news)
                            }}</span>
                        </button>
                    </div>
                </div>

                <ul
                    v-if="filteredNews.length"
                    class="mt-6 grid gap-3 md:grid-cols-2"
                >
                    <li
                        v-for="n in filteredNews.slice(0, newsLimit)"
                        :key="n.url"
                    >
                        <a
                            :href="n.url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="group flex h-full gap-3 rounded-xl border border-white/10 bg-white/[0.03] p-3 transition-colors hover:border-white/20 hover:bg-white/[0.06] focus-visible:outline-2 focus-visible:outline-flood"
                        >
                            <img
                                v-if="n.image"
                                :src="n.image"
                                alt=""
                                loading="lazy"
                                referrerpolicy="no-referrer"
                                class="size-20 shrink-0 rounded-lg object-cover"
                                @error="
                                    ($event.target as HTMLImageElement).remove()
                                "
                            />
                            <span class="min-w-0">
                                <span
                                    class="line-clamp-3 font-semibold group-hover:underline"
                                    >{{ n.title }}</span
                                >
                                <span
                                    class="mt-1 flex flex-wrap items-center gap-x-2 text-xs text-chalk/55"
                                >
                                    <span
                                        :class="[
                                            'size-2 rounded-full',
                                            n.club === 'gremio'
                                                ? 'bg-sky-400'
                                                : n.club === 'inter'
                                                  ? 'bg-red-500'
                                                  : 'bg-chalk/60',
                                        ]"
                                        aria-hidden="true"
                                    />
                                    {{ n.source }} · {{ ago(n.published_at) }}
                                    <ExternalLink
                                        class="size-3"
                                        aria-hidden="true"
                                    />
                                </span>
                            </span>
                        </a>
                    </li>
                </ul>
                <p v-else class="mt-6 flex items-center gap-2 text-chalk/60">
                    <Newspaper class="size-4" /> As notícias estão chegando.
                    Volte em alguns minutos.
                </p>
                <button
                    v-if="filteredNews.length > newsLimit"
                    type="button"
                    class="mt-4 rounded-md bg-white/[0.06] px-4 py-2 text-sm font-semibold hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-flood"
                    @click="newsLimit += 12"
                >
                    Mais notícias
                </button>
            </section>

            <!-- Videos -->
            <section id="videos" aria-labelledby="videos-title">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <h2
                        id="videos-title"
                        class="font-display text-3xl font-black tracking-tight uppercase sm:text-4xl"
                    >
                        Vídeos e programas
                    </h2>
                    <div
                        class="flex flex-wrap gap-1.5"
                        role="group"
                        aria-label="Filtrar vídeos"
                    >
                        <button
                            v-for="f in clubFilters"
                            :key="f.value"
                            type="button"
                            :aria-pressed="videoFilter === f.value"
                            class="rounded-md bg-white/[0.06] px-3 py-1.5 text-sm text-chalk/80 transition-colors hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-flood aria-pressed:bg-sky-500 aria-pressed:font-semibold aria-pressed:text-white"
                            @click="
                                videoFilter = f.value;
                                videoLimit = 8;
                            "
                        >
                            {{ f.label }}
                            <span class="text-xs opacity-70">{{
                                count(f.value, media.videos)
                            }}</span>
                        </button>
                    </div>
                </div>

                <ul
                    v-if="filteredVideos.length"
                    class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4"
                >
                    <li
                        v-for="v in filteredVideos.slice(0, videoLimit)"
                        :key="v.id"
                        class="overflow-hidden rounded-xl border border-white/10 bg-white/[0.03]"
                    >
                        <div class="relative aspect-video bg-black">
                            <iframe
                                v-if="playing === v.id"
                                :src="`https://www.youtube-nocookie.com/embed/${v.id}?autoplay=1&rel=0`"
                                :title="v.title"
                                class="absolute inset-0 size-full"
                                allow="
                                    autoplay;
                                    encrypted-media;
                                    picture-in-picture;
                                    fullscreen;
                                "
                                allowfullscreen
                            />
                            <button
                                v-else
                                type="button"
                                class="group absolute inset-0 focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-flood"
                                @click="playing = v.id"
                            >
                                <img
                                    :src="`https://i.ytimg.com/vi/${v.id}/hqdefault.jpg`"
                                    alt=""
                                    loading="lazy"
                                    class="size-full object-cover transition-opacity group-hover:opacity-80"
                                />
                                <span
                                    class="absolute inset-0 m-auto flex size-12 items-center justify-center rounded-full bg-red-600 text-white shadow-lg"
                                >
                                    <Play class="ml-0.5 size-5 fill-current" />
                                </span>
                                <span class="sr-only"
                                    >Assistir: {{ v.title }}</span
                                >
                            </button>
                        </div>
                        <div class="p-3">
                            <p class="line-clamp-2 text-sm font-semibold">
                                {{ v.title }}
                            </p>
                            <p class="mt-1 text-xs text-chalk/55">
                                {{ v.channel }} · {{ ago(v.published_at) }}
                            </p>
                        </div>
                    </li>
                </ul>
                <p v-else class="mt-6 flex items-center gap-2 text-chalk/60">
                    <MonitorPlay class="size-4" /> Os vídeos estão chegando.
                    Volte em alguns minutos.
                </p>
                <button
                    v-if="filteredVideos.length > videoLimit"
                    type="button"
                    class="mt-4 rounded-md bg-white/[0.06] px-4 py-2 text-sm font-semibold hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-flood"
                    @click="videoLimit += 8"
                >
                    Mais vídeos
                </button>
            </section>

            <!-- Radios -->
            <section id="radios" aria-labelledby="radios-title">
                <h2
                    id="radios-title"
                    class="font-display text-3xl font-black tracking-tight uppercase sm:text-4xl"
                >
                    Rádios ao vivo
                </h2>
                <p class="mt-1 text-chalk/70">
                    Para ouvir a resenha da dupla no rádio, direto do site de
                    cada emissora.
                </p>
                <ul class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <li v-for="r in radios" :key="r.name">
                        <a
                            :href="r.url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="flex h-full items-center gap-3 rounded-xl border border-white/10 bg-white/[0.03] p-4 transition-colors hover:border-white/20 hover:bg-white/[0.06] focus-visible:outline-2 focus-visible:outline-flood"
                        >
                            <span
                                class="flex size-10 shrink-0 items-center justify-center rounded-full bg-sky-500/20 text-sky-300"
                            >
                                <Radio class="size-5" />
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block font-semibold">{{
                                    r.name
                                }}</span>
                                <span class="block text-sm text-chalk/60">
                                    {{ r.frequency
                                    }}<template v-if="r.frequency && r.note">
                                        · </template
                                    >{{ r.note }}
                                </span>
                            </span>
                            <span class="text-sm font-semibold text-sky-300"
                                >Ouvir</span
                            >
                        </a>
                    </li>
                </ul>
            </section>

            <p class="border-t border-white/10 pt-6 text-xs text-chalk/50">
                Notícias, vídeos e transmissões são dos respectivos veículos: os
                links levam para a fonte. Lista atualizada a cada 10
                minutos<template v-if="media.updated_at">
                    (última vez {{ ago(media.updated_at) }})</template
                >. A seção de zoeira é sátira e opinião do Lance ao Vivo.
            </p>
        </div>
    </PublicShell>
</template>
