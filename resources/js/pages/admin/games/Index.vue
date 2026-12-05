<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { useEchoPublic } from '@laravel/echo-vue';
import {
    CalendarPlus,
    CloudDownload,
    ExternalLink,
    Pencil,
    Radio,
    Trash2,
} from '@lucide/vue';
import { computed, defineComponent, ref, watch } from 'vue';
import ConfirmDelete from '@/components/admin/ConfirmDelete.vue';
import ListPagination from '@/components/admin/ListPagination.vue';
import ListSearch from '@/components/admin/ListSearch.vue';
import Heading from '@/components/Heading.vue';
import TeamCrest from '@/components/match/TeamCrest.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useMatchClock } from '@/composables/useMatchClock';
import { formatKickoff, matchUrl } from '@/lib/match';
import {
    create,
    destroy,
    edit,
    importMethod,
    index,
    live,
} from '@/routes/admin/games';
import type { GameSummary, Pagination } from '@/types';

defineOptions({ layout: { breadcrumbs: [{ title: 'Jogos', href: index() }] } });

type Tab = 'upcoming' | 'finished';

const props = defineProps<{
    games: GameSummary[];
    pagination: Pagination;
    search: string;
    /** Upcoming lists live matches first, then the next kickoffs. */
    tab: Tab;
    counts: Record<Tab, number>;
}>();

const games = ref<GameSummary[]>(props.games);

const page = usePage();
const can = computed(() => page.props.auth.can);

const tabs = computed(() => [
    { id: 'upcoming' as const, label: 'Próximos e ao vivo' },
    { id: 'finished' as const, label: 'Encerrados' },
]);

/** The other tab keeps the search and starts on its first page. */
function tabUrl(tab: Tab): string {
    const url = new URL(page.url, window.location.origin);

    url.searchParams.delete('pagina');

    if (tab === 'finished') {
        url.searchParams.set('situacao', 'encerrados');
    } else {
        url.searchParams.delete('situacao');
    }

    return url.pathname + url.search;
}

const nothingAtAll = computed(
    () => !props.search && props.counts.upcoming + props.counts.finished === 0,
);

watch(
    () => props.games,
    (value) => (games.value = value),
);

// Another narrator may be running a game; keep its row current.
useEchoPublic<{ game: GameSummary }>('games', '.game.summary', ({ game }) => {
    games.value = games.value.map((g) => (g.id === game.id ? game : g));
});

const groups = computed(() => [
    {
        id: 'live',
        title: 'Ao vivo',
        games: games.value.filter((g) => g.is_live),
    },
    {
        id: 'scheduled',
        title: 'Agendados',
        games: games.value.filter((g) => g.status === 'scheduled'),
    },
    {
        id: 'finished',
        title: 'Encerrados',
        games: games.value.filter((g) => g.status === 'finished'),
    },
]);

const LiveClock = defineComponent({
    props: { game: { type: Object as () => GameSummary, required: true } },
    setup(p) {
        const clock = useMatchClock(() => p.game);

        return () => clock.label.value;
    },
});
</script>

<template>
    <Head title="Jogos" />

    <div class="mx-auto w-full max-w-5xl space-y-10 p-4 md:p-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                title="Jogos"
                description="Escolha uma partida para narrar ou cadastre a próxima."
            />
            <div v-if="can.manage_games" class="flex flex-wrap gap-2">
                <Button as-child variant="outline">
                    <Link :href="importMethod()">
                        <CloudDownload class="size-4" />
                        Buscar jogos online
                    </Link>
                </Button>
                <Button as-child>
                    <Link :href="create()">
                        <CalendarPlus class="size-4" />
                        Novo jogo
                    </Link>
                </Button>
            </div>
        </div>

        <div
            v-if="!nothingAtAll"
            class="flex flex-wrap items-center justify-between gap-3"
        >
            <nav
                aria-label="Situação dos jogos"
                class="inline-flex rounded-lg bg-muted p-1"
            >
                <Link
                    v-for="t in tabs"
                    :key="t.id"
                    :href="tabUrl(t.id)"
                    preserve-state
                    :aria-current="tab === t.id ? 'page' : undefined"
                    class="rounded-md px-3 py-1.5 text-sm font-medium transition-colors focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                    :class="
                        tab === t.id
                            ? 'bg-background text-foreground shadow-sm'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                >
                    {{ t.label }}
                    <span class="ml-1 text-xs tabular-nums opacity-70">{{
                        counts[t.id]
                    }}</span>
                </Link>
            </nav>
            <ListSearch
                :search="search"
                placeholder="Buscar por time, campeonato ou estádio"
                label="Buscar jogos"
            />
        </div>

        <p
            v-if="!nothingAtAll && games.length === 0"
            class="rounded-lg border border-dashed p-8 text-center text-muted-foreground"
        >
            <template v-if="search"
                >Nenhum jogo
                {{ tab === 'finished' ? 'encerrado' : 'próximo' }} encontrado
                para “{{ search }}”.</template
            >
            <template v-else-if="tab === 'finished'"
                >Nenhum jogo encerrado ainda.</template
            >
            <template v-else
                >Nenhum jogo na agenda. Os encerrados estão na outra
                aba.</template
            >
        </p>

        <p
            v-if="nothingAtAll"
            class="rounded-lg border border-dashed p-8 text-center text-muted-foreground"
        >
            <template v-if="can.manage_games"
                >Nenhuma partida cadastrada. Cadastre os times e depois crie o
                primeiro jogo.</template
            >
            <template v-else
                >Nenhuma partida na agenda ainda. Quando alguém cadastrar um
                jogo, ele aparece aqui.</template
            >
        </p>

        <template v-for="group in groups" :key="group.id">
            <section
                v-if="group.games.length"
                :aria-labelledby="`grupo-${group.id}`"
            >
                <h2
                    :id="`grupo-${group.id}`"
                    class="mb-3 flex items-center gap-2 text-sm font-semibold text-muted-foreground"
                >
                    <span
                        v-if="group.id === 'live'"
                        class="live-dot size-2 rounded-full bg-card-red"
                    />
                    {{ group.title }}
                </h2>

                <ul class="divide-y overflow-hidden rounded-xl border bg-card">
                    <li
                        v-for="game in group.games"
                        :key="game.id"
                        class="grid grid-cols-1 items-center gap-3 p-4 sm:grid-cols-[minmax(0,1fr)_auto] sm:gap-6"
                    >
                        <div
                            class="grid min-w-0 grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-3"
                        >
                            <span
                                class="flex min-w-0 items-center justify-end gap-2 text-right font-semibold"
                            >
                                <span class="truncate">{{
                                    game.home_team.name
                                }}</span>
                                <TeamCrest
                                    :team="game.home_team"
                                    class="h-7 w-6 shrink-0"
                                />
                            </span>
                            <span class="min-w-16 text-center">
                                <span
                                    v-if="game.status !== 'scheduled'"
                                    class="block font-display text-2xl leading-none font-black tabular-nums"
                                >
                                    {{ game.home_score }}–{{ game.away_score }}
                                </span>
                                <span
                                    v-else
                                    class="block font-display text-xl leading-none font-bold"
                                >
                                    {{ formatKickoff(game.kickoff_at, 'time') }}
                                </span>
                                <span
                                    class="mt-1 block text-xs text-muted-foreground"
                                >
                                    <LiveClock
                                        v-if="game.is_live"
                                        :game="game"
                                    />
                                    <template v-else>{{
                                        formatKickoff(game.kickoff_at, 'day')
                                    }}</template>
                                </span>
                            </span>
                            <span
                                class="flex min-w-0 items-center gap-2 font-semibold"
                            >
                                <TeamCrest
                                    :team="game.away_team"
                                    class="h-7 w-6 shrink-0"
                                />
                                <span class="truncate">{{
                                    game.away_team.name
                                }}</span>
                            </span>
                            <span
                                class="col-span-3 flex flex-wrap items-center justify-center gap-2 text-xs text-muted-foreground"
                            >
                                <Badge
                                    v-if="game.is_live"
                                    class="bg-card-red text-white"
                                    >{{ game.status_label }}</Badge
                                >
                                <Badge v-else variant="outline">{{
                                    game.status_label
                                }}</Badge>
                                <span
                                    >{{ game.competition
                                    }}<template v-if="game.round"
                                        >, {{ game.round }}</template
                                    ></span
                                >
                            </span>
                        </div>

                        <div
                            class="flex items-center justify-center gap-1.5 sm:justify-end"
                        >
                            <Button
                                v-if="can.narrate"
                                as-child
                                :variant="game.is_live ? 'default' : 'outline'"
                                size="sm"
                            >
                                <Link :href="live(game.id)">
                                    <Radio class="size-4" />
                                    Narrar
                                </Link>
                            </Button>
                            <Button
                                v-if="can.manage_games"
                                as-child
                                variant="ghost"
                                size="icon"
                                class="size-8"
                            >
                                <Link
                                    :href="edit(game.id)"
                                    :aria-label="`Editar ${game.home_team.name} x ${game.away_team.name}`"
                                >
                                    <Pencil class="size-4" />
                                </Link>
                            </Button>
                            <Button
                                as-child
                                variant="ghost"
                                size="icon"
                                class="size-8"
                            >
                                <a
                                    :href="matchUrl(game)"
                                    target="_blank"
                                    rel="noopener"
                                    aria-label="Abrir página pública"
                                >
                                    <ExternalLink class="size-4" />
                                </a>
                            </Button>
                            <ConfirmDelete
                                v-if="can.manage_games"
                                :title="`Excluir ${game.home_team.short_name} x ${game.away_team.short_name}?`"
                                description="A partida sai do site com placar, escalações e toda a narração. Não dá para desfazer."
                                :href="destroy(game.id)"
                            >
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    class="size-8 text-muted-foreground hover:text-destructive"
                                    aria-label="Excluir jogo"
                                >
                                    <Trash2 class="size-4" />
                                </Button>
                            </ConfirmDelete>
                        </div>
                    </li>
                </ul>
            </section>
        </template>

        <ListPagination :pagination="pagination" :noun="['jogo', 'jogos']" />
    </div>
</template>
