<script setup lang="ts">
import { computed } from 'vue';
import { STAT_KEYS, STAT_LABELS } from '@/lib/match';
import type { GamePayload } from '@/types';

const props = defineProps<{ game: GamePayload }>();

const rows = computed(() =>
    STAT_KEYS.map((key) => {
        const home = props.game.stats.home[key] ?? 0;
        const away = props.game.stats.away[key] ?? 0;
        const total = home + away;

        return {
            key,
            label: STAT_LABELS[key],
            home,
            away,
            suffix: key === 'possession' ? '%' : '',
            share: total === 0 ? 50 : (home / total) * 100,
            empty: total === 0,
        };
    }),
);
</script>

<template>
    <section aria-labelledby="stats-title">
        <h2 id="stats-title" class="sr-only">Estatísticas</h2>

        <div
            class="mb-4 flex items-center justify-between text-sm font-medium text-chalk/70"
        >
            <span class="flex items-center gap-2">
                <span
                    class="size-2.5 rounded-full"
                    :style="{ backgroundColor: game.home_team.primary_color }"
                />
                {{ game.home_team.short_name }}
            </span>
            <span class="flex items-center gap-2">
                {{ game.away_team.short_name }}
                <span
                    class="size-2.5 rounded-full"
                    :style="{ backgroundColor: game.away_team.primary_color }"
                />
            </span>
        </div>

        <dl class="space-y-4">
            <div v-for="row in rows" :key="row.key">
                <div
                    class="mb-1.5 grid grid-cols-[3rem_1fr_3rem] items-baseline"
                >
                    <span class="font-display text-xl font-bold"
                        >{{ row.home }}{{ row.suffix }}</span
                    >
                    <dt class="text-center text-sm text-chalk/70">
                        {{ row.label }}
                    </dt>
                    <span class="text-right font-display text-xl font-bold"
                        >{{ row.away }}{{ row.suffix }}</span
                    >
                </div>
                <dd
                    class="flex h-1.5 gap-1"
                    :aria-label="`${row.label}: ${row.home} a ${row.away}`"
                >
                    <span
                        class="rounded-full transition-[flex-grow] duration-700"
                        :style="{
                            flexGrow: row.share,
                            backgroundColor: row.empty
                                ? 'rgba(238,243,236,.15)'
                                : game.home_team.primary_color,
                        }"
                    />
                    <span
                        class="rounded-full transition-[flex-grow] duration-700"
                        :style="{
                            flexGrow: 100 - row.share,
                            backgroundColor: row.empty
                                ? 'rgba(238,243,236,.15)'
                                : game.away_team.primary_color,
                        }"
                    />
                </dd>
            </div>
        </dl>
    </section>
</template>
