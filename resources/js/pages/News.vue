<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import PublicShell from '@/components/match/PublicShell.vue';
import NewsCard from '@/components/news/NewsCard.vue';
import { news as newsPage } from '@/routes';
import type { NewsClub, NewsItem } from '@/types';

const props = defineProps<{
    news: NewsItem[];
    pagination: {
        current: number;
        last: number;
        total: number;
        prev: string | null;
        next: string | null;
        /** Page number → its address. */
        pages: Record<string, string>;
    };
    clubs: NewsClub[];
    /** The chosen club's slug; null shows every headline. */
    club: string | null;
}>();

const current = computed(
    () => props.clubs.find((c) => c.slug === props.club) ?? null,
);

/** First, last and the pages around the current one, with gaps as null. */
const pageList = computed(() => {
    const { current: page, last } = props.pagination;
    const list: (number | null)[] = [];

    for (let p = 1; p <= last; p++) {
        if (p === 1 || p === last || Math.abs(p - page) <= 1) {
            list.push(p);
        } else if (list[list.length - 1] !== null) {
            list.push(null);
        }
    }

    return list;
});

const clubLink = (slug: string | null) =>
    newsPage(slug ? { query: { clube: slug } } : undefined);
</script>

<template>
    <Head
        :title="current ? `Notícias do ${current.name}` : 'Notícias do futebol'"
    />

    <PublicShell>
        <section class="pitch-stripes border-b border-white/[0.08] bg-pitch">
            <div class="mx-auto max-w-6xl px-4 py-10 sm:px-6">
                <h1
                    class="font-display text-[clamp(2.4rem,6vw,4rem)] leading-[0.95] font-black text-balance"
                >
                    {{
                        current
                            ? `Notícias do ${current.name}`
                            : 'Notícias do futebol'
                    }}
                </h1>
                <p class="mt-3 max-w-xl text-chalk/75">
                    As últimas manchetes dos principais sites de futebol. Toque
                    no escudo do seu time para ver só as dele.
                </p>

                <nav aria-label="Filtrar por time da Série A" class="mt-8">
                    <ul class="flex flex-wrap gap-2">
                        <li>
                            <Link
                                :href="clubLink(null)"
                                preserve-scroll
                                :aria-current="
                                    club === null ? 'page' : undefined
                                "
                                class="flex h-12 items-center rounded-xl border px-4 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-flood"
                                :class="
                                    club === null
                                        ? 'border-flood bg-flood text-pitch-deep'
                                        : 'border-white/10 bg-white/[0.04] hover:border-white/25 hover:bg-white/[0.08]'
                                "
                            >
                                Todos
                            </Link>
                        </li>
                        <li v-for="c in clubs" :key="c.slug">
                            <Link
                                :href="clubLink(c.slug)"
                                preserve-scroll
                                :title="c.name"
                                :aria-current="
                                    club === c.slug ? 'page' : undefined
                                "
                                class="flex size-12 items-center justify-center rounded-xl border p-2 transition-[colors,transform] hover:-translate-y-0.5 focus-visible:outline-2 focus-visible:outline-flood"
                                :class="
                                    club === c.slug
                                        ? 'border-flood bg-white/15 ring-2 ring-flood/60'
                                        : 'border-white/10 bg-white/[0.04] hover:border-white/25 hover:bg-white/[0.08]'
                                "
                            >
                                <img
                                    :src="c.crest"
                                    :alt="c.name"
                                    loading="lazy"
                                    referrerpolicy="no-referrer"
                                    class="size-full object-contain drop-shadow"
                                />
                            </Link>
                        </li>
                    </ul>
                </nav>
            </div>
        </section>

        <div class="mx-auto max-w-6xl px-4 py-10 sm:px-6">
            <p
                v-if="pagination.total"
                class="mb-4 text-sm text-chalk/55"
                aria-live="polite"
            >
                {{ pagination.total }}
                {{ pagination.total === 1 ? 'notícia' : 'notícias' }}
                <template v-if="pagination.last > 1"
                    >· página {{ pagination.current }} de
                    {{ pagination.last }}</template
                >
            </p>

            <ul
                v-if="news.length"
                class="grid gap-3 md:grid-cols-2 lg:grid-cols-3"
            >
                <li v-for="item in news" :key="item.url">
                    <NewsCard :item="item" />
                </li>
            </ul>
            <div v-else class="py-10">
                <h2 class="font-display text-2xl font-bold">
                    Nenhuma notícia por aqui agora
                </h2>
                <p class="mt-2 max-w-md text-chalk/70">
                    <template v-if="current"
                        >Ainda não chegou manchete recente sobre o
                        {{ current.name }}.
                        <Link
                            :href="clubLink(null)"
                            class="text-flood underline-offset-4 hover:underline"
                            >Ver todas as notícias</Link
                        >.</template
                    >
                    <template v-else
                        >As notícias estão chegando. Volte em alguns
                        minutos.</template
                    >
                </p>
            </div>

            <nav
                v-if="pagination.last > 1"
                aria-label="Páginas de notícias"
                class="mt-8 flex flex-wrap items-center justify-center gap-1.5"
            >
                <Link
                    v-if="pagination.prev"
                    :href="pagination.prev"
                    class="flex h-10 items-center gap-1 rounded-md px-3 text-sm font-semibold hover:bg-white/[0.06] focus-visible:outline-2 focus-visible:outline-flood"
                >
                    <ChevronLeft class="size-4" aria-hidden="true" />
                    Anterior
                </Link>
                <template v-for="(p, i) in pageList" :key="p ?? `gap${i}`">
                    <span v-if="p === null" class="px-1 text-chalk/40">…</span>
                    <Link
                        v-else
                        :href="pagination.pages[p]"
                        :aria-current="
                            p === pagination.current ? 'page' : undefined
                        "
                        :aria-label="`Página ${p}`"
                        class="flex size-10 items-center justify-center rounded-md text-sm font-semibold tabular-nums focus-visible:outline-2 focus-visible:outline-flood"
                        :class="
                            p === pagination.current
                                ? 'bg-flood text-pitch-deep'
                                : 'hover:bg-white/[0.06]'
                        "
                    >
                        {{ p }}
                    </Link>
                </template>
                <Link
                    v-if="pagination.next"
                    :href="pagination.next"
                    class="flex h-10 items-center gap-1 rounded-md px-3 text-sm font-semibold hover:bg-white/[0.06] focus-visible:outline-2 focus-visible:outline-flood"
                >
                    Próxima
                    <ChevronRight class="size-4" aria-hidden="true" />
                </Link>
            </nav>
        </div>
    </PublicShell>
</template>
