<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import TeamCrest from '@/components/match/TeamCrest.vue';
import { useMatchClock } from '@/composables/useMatchClock';
import { matchUrl } from '@/lib/match';
import type { GameSummary } from '@/types';

const props = defineProps<{ game: GameSummary }>();

const clock = useMatchClock(() => props.game);
</script>

<template>
    <Link
        :href="matchUrl(game)"
        class="group relative block overflow-hidden rounded-xl border border-white/10 bg-turf transition-colors hover:border-flood/60 hover:bg-turf-light focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-flood"
    >
        <!-- team colour edges -->
        <span
            class="absolute inset-y-0 left-0 w-1.5"
            :style="{ backgroundColor: game.home_team.primary_color }"
        />
        <span
            class="absolute inset-y-0 right-0 w-1.5"
            :style="{ backgroundColor: game.away_team.primary_color }"
        />

        <div
            class="flex items-center justify-between gap-3 px-5 pt-3 text-sm text-chalk/70 sm:px-7"
        >
            <span class="truncate"
                >{{ game.competition
                }}<template v-if="game.round"
                    >, {{ game.round }}</template
                ></span
            >
            <span
                class="inline-flex shrink-0 items-center gap-1.5 rounded bg-flood px-2 py-0.5 font-display text-base font-bold text-pitch-deep tabular-nums"
            >
                <span
                    v-if="game.status !== 'half_time'"
                    class="live-dot size-1.5 rounded-full bg-card-red"
                />
                {{ clock.label.value }}
            </span>
        </div>

        <div
            class="grid grid-cols-[1fr_auto_1fr] items-center gap-3 px-5 pt-2 pb-4 sm:gap-6 sm:px-7"
        >
            <div class="flex min-w-0 items-center justify-end gap-3">
                <span
                    class="truncate text-right font-display text-xl font-extrabold sm:text-2xl"
                >
                    <span class="sm:hidden">{{
                        game.home_team.short_name
                    }}</span>
                    <span class="hidden sm:inline">{{
                        game.home_team.name
                    }}</span>
                </span>
                <TeamCrest :team="game.home_team" class="h-11 w-9 shrink-0" />
            </div>
            <p
                class="font-display text-5xl leading-none font-black tabular-nums sm:text-6xl"
            >
                <span :key="`h${game.home_score}`" class="score-tick">{{
                    game.home_score
                }}</span>
                <span class="mx-1.5 text-chalk/35">–</span>
                <span :key="`a${game.away_score}`" class="score-tick">{{
                    game.away_score
                }}</span>
            </p>
            <div class="flex min-w-0 items-center gap-3">
                <TeamCrest :team="game.away_team" class="h-11 w-9 shrink-0" />
                <span
                    class="truncate font-display text-xl font-extrabold sm:text-2xl"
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
    </Link>
</template>
