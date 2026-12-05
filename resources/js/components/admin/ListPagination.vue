<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import type { Pagination } from '@/types';

/* Page links of a panel list (`?pagina=`), keeping the search and filters. */
const props = withDefaults(
    defineProps<{
        pagination: Pagination;
        noun?: [string, string];
        /** For a list low on the page: stay there when the page changes. */
        preserveScroll?: boolean;
    }>(),
    { noun: () => ['item', 'itens'], preserveScroll: false },
);

const page = usePage();

function urlFor(n: number): string {
    const url = new URL(page.url, window.location.origin);

    if (n === 1) {
        url.searchParams.delete('pagina');
    } else {
        url.searchParams.set('pagina', String(n));
    }

    return url.pathname + url.search;
}

/** First, last and the pages around the current one; null marks a gap. */
const pages = computed(() => {
    const { current, last } = props.pagination;
    const list: (number | null)[] = [];

    for (let n = 1; n <= last; n++) {
        if (n === 1 || n === last || Math.abs(n - current) <= 1) {
            list.push(n);
        } else if (list[list.length - 1] !== null) {
            list.push(null);
        }
    }

    return list;
});

const linkClass =
    'flex h-9 min-w-9 items-center justify-center gap-1 rounded-md px-2.5 text-sm font-medium transition-colors focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none';
</script>

<template>
    <div
        v-if="pagination.total > 0"
        class="flex flex-wrap items-center justify-between gap-3"
    >
        <p class="text-sm text-muted-foreground">
            <template v-if="pagination.last > 1"
                >{{ pagination.from }}–{{ pagination.to }} de </template
            >{{ pagination.total }}
            {{ pagination.total === 1 ? noun[0] : noun[1] }}
        </p>

        <nav
            v-if="pagination.last > 1"
            aria-label="Páginas"
            class="flex flex-wrap items-center gap-1"
        >
            <Link
                v-if="pagination.current > 1"
                :href="urlFor(pagination.current - 1)"
                :preserve-scroll="preserveScroll"
                :class="[linkClass, 'hover:bg-accent']"
            >
                <ChevronLeft class="size-4" aria-hidden="true" />
                <span class="max-sm:sr-only">Anterior</span>
            </Link>
            <template v-for="(n, i) in pages" :key="n ?? `gap${i}`">
                <span
                    v-if="n === null"
                    class="px-1 text-muted-foreground"
                    aria-hidden="true"
                    >…</span
                >
                <Link
                    v-else
                    :href="urlFor(n)"
                    :preserve-scroll="preserveScroll"
                    :aria-current="
                        n === pagination.current ? 'page' : undefined
                    "
                    :aria-label="`Página ${n}`"
                    :class="[
                        linkClass,
                        'tabular-nums',
                        n === pagination.current
                            ? 'bg-primary text-primary-foreground'
                            : 'hover:bg-accent',
                    ]"
                >
                    {{ n }}
                </Link>
            </template>
            <Link
                v-if="pagination.current < pagination.last"
                :href="urlFor(pagination.current + 1)"
                :preserve-scroll="preserveScroll"
                :class="[linkClass, 'hover:bg-accent']"
            >
                <span class="max-sm:sr-only">Próxima</span>
                <ChevronRight class="size-4" aria-hidden="true" />
            </Link>
        </nav>
    </div>
</template>
