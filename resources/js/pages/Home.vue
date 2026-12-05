<script setup lang="ts">
import { Deferred, Head, Link } from '@inertiajs/vue3';
import { ArrowRight, Newspaper } from '@lucide/vue';
import { useEchoPublic } from '@laravel/echo-vue';
import { computed, ref, watch } from 'vue';
import ContactForm from '@/components/ContactForm.vue';
import LiveStrip from '@/components/match/LiveStrip.vue';
import PublicShell from '@/components/match/PublicShell.vue';
import TeamCrest from '@/components/match/TeamCrest.vue';
import NewsCard from '@/components/news/NewsCard.vue';
import { useLiveFallback } from '@/composables/useLiveFallback';
import { formatKickoff, matchUrl } from '@/lib/match';
import { news as newsPage } from '@/routes';
import type { ChannelSummary, GameSummary, NewsItem } from '@/types';

const props = defineProps<{
    live: GameSummary[];
    upcoming: GameSummary[];
    finished: GameSummary[];
    /** A channel's page lists only its games; null is the main site. */
    channel: ChannelSummary | null;
    /** Main site only, deferred: the latest football headlines. */
    news?: NewsItem[];
}>();

/*
 * One map of every game we know about. Broadcast summaries are upserted, so a
 * game that kicks off or ends moves between sections without a reload.
 */
const games = ref(new Map<number, GameSummary>());

function seed() {
    games.value = new Map(
        [...props.live, ...props.upcoming, ...props.finished].map((g) => [
            g.id,
            g,
        ]),
    );
}

seed();
watch(() => [props.live, props.upcoming, props.finished], seed);

useEchoPublic<{ game: GameSummary }>(
    props.channel ? `channel.${props.channel.id}.games` : 'games',
    '.game.summary',
    ({ game }) => {
        const next = new Map(games.value);

        next.set(game.id, game);
        games.value = next;
    },
);

useLiveFallback(['live', 'upcoming', 'finished']);

const kickoff = (g: GameSummary) => Date.parse(g.kickoff_at);
const all = computed(() => [...games.value.values()]);

const live = computed(() =>
    all.value.filter((g) => g.is_live).sort((a, b) => kickoff(a) - kickoff(b)),
);
const upcoming = computed(() =>
    all.value
        .filter((g) => g.status === 'scheduled')
        .sort((a, b) => kickoff(a) - kickoff(b))
        .slice(0, 8),
);
const finished = computed(() =>
    all.value
        .filter((g) => g.status === 'finished')
        .sort((a, b) => kickoff(b) - kickoff(a))
        .slice(0, 8),
);

const nothingYet = computed(() => all.value.length === 0);
</script>

<template>
    <Head
        :title="
            [
                live.length ? `${live.length} ao vivo` : '',
                channel?.name ?? 'Jogos',
            ]
                .filter(Boolean)
                .join(' · ')
        "
    />

    <PublicShell :channel="channel">
        <section class="pitch-stripes border-b border-white/[0.08] bg-pitch">
            <div class="mx-auto max-w-6xl px-4 py-10 sm:px-6 sm:py-14">
                <h1
                    class="max-w-3xl font-display text-[clamp(2.6rem,7vw,4.75rem)] leading-[0.95] font-black text-balance"
                >
                    {{
                        channel
                            ? channel.name
                            : 'Cada lance, no minuto em que acontece.'
                    }}
                </h1>
                <p class="mt-4 max-w-xl text-lg text-chalk/75">
                    Placar, escalações e narração escrita das partidas,
                    atualizados sozinhos enquanto você acompanha.
                </p>

                <div v-if="live.length" class="mt-10">
                    <h2
                        class="mb-4 flex items-center gap-2.5 font-display text-2xl font-bold"
                    >
                        <span
                            class="live-dot size-2.5 rounded-full bg-card-red"
                        />
                        Ao vivo agora
                    </h2>
                    <TransitionGroup
                        tag="ul"
                        class="grid grid-cols-1 gap-3 lg:grid-cols-2"
                        move-class="transition-transform duration-500"
                    >
                        <li v-for="game in live" :key="game.id">
                            <LiveStrip :game="game" />
                        </li>
                    </TransitionGroup>
                </div>
                <p v-else-if="!nothingYet" class="mt-10 text-chalk/65">
                    Nenhum jogo rolando agora. A narração começa aqui assim que
                    a bola rolar.
                </p>
            </div>
        </section>

        <div
            class="mx-auto grid max-w-6xl gap-12 px-4 py-10 sm:px-6 lg:grid-cols-2 lg:gap-16"
        >
            <section v-if="upcoming.length" aria-labelledby="proximos">
                <h2 id="proximos" class="mb-2 font-display text-2xl font-bold">
                    Próximos jogos
                </h2>
                <ul class="divide-y divide-white/[0.08]">
                    <li v-for="game in upcoming" :key="game.id">
                        <Link
                            :href="matchUrl(game)"
                            class="-mx-3 grid grid-cols-[4.5rem_1fr] items-center gap-4 rounded-lg px-3 py-3.5 transition-colors hover:bg-white/[0.04] focus-visible:outline-2 focus-visible:outline-flood"
                        >
                            <span class="leading-tight">
                                <span
                                    class="block font-display text-2xl font-bold"
                                    >{{
                                        formatKickoff(game.kickoff_at, 'time')
                                    }}</span
                                >
                                <span class="block text-xs text-chalk/60">{{
                                    formatKickoff(game.kickoff_at, 'day')
                                }}</span>
                            </span>
                            <span class="min-w-0">
                                <span
                                    class="flex items-center gap-2 font-semibold"
                                >
                                    <TeamCrest
                                        :team="game.home_team"
                                        class="h-5 w-4 shrink-0"
                                    />
                                    <span class="truncate">{{
                                        game.home_team.name
                                    }}</span>
                                </span>
                                <span
                                    class="mt-1 flex items-center gap-2 font-semibold"
                                >
                                    <TeamCrest
                                        :team="game.away_team"
                                        class="h-5 w-4 shrink-0"
                                    />
                                    <span class="truncate">{{
                                        game.away_team.name
                                    }}</span>
                                </span>
                                <span
                                    class="mt-1 block truncate text-sm text-chalk/55"
                                >
                                    {{ game.competition
                                    }}<template v-if="game.venue"
                                        >, {{ game.venue }}</template
                                    >
                                </span>
                            </span>
                        </Link>
                    </li>
                </ul>
            </section>

            <section v-if="finished.length" aria-labelledby="resultados">
                <h2
                    id="resultados"
                    class="mb-2 font-display text-2xl font-bold"
                >
                    Resultados
                </h2>
                <ul class="divide-y divide-white/[0.08]">
                    <li v-for="game in finished" :key="game.id">
                        <Link
                            :href="matchUrl(game)"
                            class="-mx-3 block rounded-lg px-3 py-3.5 transition-colors hover:bg-white/[0.04] focus-visible:outline-2 focus-visible:outline-flood"
                        >
                            <span
                                class="grid grid-cols-[1fr_auto] gap-x-4 gap-y-1"
                            >
                                <span
                                    class="flex min-w-0 items-center gap-2"
                                    :class="
                                        game.home_score > game.away_score
                                            ? 'font-bold'
                                            : 'text-chalk/75'
                                    "
                                >
                                    <TeamCrest
                                        :team="game.home_team"
                                        class="h-5 w-4 shrink-0"
                                    />
                                    <span class="truncate">{{
                                        game.home_team.name
                                    }}</span>
                                </span>
                                <span
                                    class="text-right font-display text-xl leading-6 font-bold tabular-nums"
                                    :class="{
                                        'text-chalk/60':
                                            game.home_score < game.away_score,
                                    }"
                                >
                                    {{ game.home_score }}
                                </span>
                                <span
                                    class="flex min-w-0 items-center gap-2"
                                    :class="
                                        game.away_score > game.home_score
                                            ? 'font-bold'
                                            : 'text-chalk/75'
                                    "
                                >
                                    <TeamCrest
                                        :team="game.away_team"
                                        class="h-5 w-4 shrink-0"
                                    />
                                    <span class="truncate">{{
                                        game.away_team.name
                                    }}</span>
                                </span>
                                <span
                                    class="text-right font-display text-xl leading-6 font-bold tabular-nums"
                                    :class="{
                                        'text-chalk/60':
                                            game.away_score < game.home_score,
                                    }"
                                >
                                    {{ game.away_score }}
                                </span>
                            </span>
                            <span
                                class="mt-1 block truncate text-sm text-chalk/55"
                            >
                                {{ game.competition }},
                                {{ formatKickoff(game.kickoff_at, 'day') }}
                            </span>
                        </Link>
                    </li>
                </ul>
            </section>

            <div v-if="nothingYet" class="lg:col-span-2">
                <h2 class="font-display text-2xl font-bold">
                    Ainda não há jogos marcados
                </h2>
                <p class="mt-2 max-w-md text-chalk/70">
                    Quando {{ channel ? channel.name : 'a equipe de narração' }}
                    cadastrar uma partida, ela aparece aqui com placar e lances
                    em tempo real.
                </p>
            </div>
        </div>

        <template v-if="!channel">
            <section
                aria-labelledby="noticias"
                class="border-t border-white/[0.08]"
            >
                <div class="mx-auto max-w-6xl px-4 py-10 sm:px-6">
                    <div class="flex flex-wrap items-end justify-between gap-3">
                        <h2
                            id="noticias"
                            class="flex items-center gap-2.5 font-display text-2xl font-bold"
                        >
                            <Newspaper
                                class="size-5 text-flood"
                                aria-hidden="true"
                            />
                            Notícias do futebol
                        </h2>
                        <Link
                            :href="newsPage()"
                            class="group flex items-center gap-1.5 rounded-md text-sm font-semibold text-flood hover:underline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-flood"
                        >
                            Todas as notícias e por time
                            <ArrowRight
                                class="size-4 transition-transform group-hover:translate-x-0.5"
                                aria-hidden="true"
                            />
                        </Link>
                    </div>

                    <Deferred data="news">
                        <template #fallback>
                            <ul
                                class="mt-6 grid gap-3 md:grid-cols-2 lg:grid-cols-3"
                                aria-hidden="true"
                            >
                                <li
                                    v-for="n in 6"
                                    :key="n"
                                    class="h-[6.5rem] animate-pulse rounded-xl bg-white/[0.04]"
                                />
                            </ul>
                        </template>

                        <ul
                            v-if="news?.length"
                            class="mt-6 grid gap-3 md:grid-cols-2 lg:grid-cols-3"
                        >
                            <li v-for="item in news" :key="item.url">
                                <NewsCard :item="item" />
                            </li>
                        </ul>
                        <p v-else class="mt-6 text-chalk/60">
                            As notícias estão chegando. Volte em alguns minutos.
                        </p>
                    </Deferred>
                </div>
            </section>

            <ContactForm />
        </template>
    </PublicShell>
</template>
