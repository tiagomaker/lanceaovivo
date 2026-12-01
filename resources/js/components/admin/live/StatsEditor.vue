<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Minus, Plus } from '@lucide/vue';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import TeamCrest from '@/components/match/TeamCrest.vue';
import { STAT_KEYS, STAT_LABELS } from '@/lib/match';
import { stats as statsRoute } from '@/routes/admin/games';
import type { GamePayload, Side, SideStats, StatKey } from '@/types';

const props = defineProps<{ game: GamePayload }>();

const local = reactive<{ home: SideStats; away: SideStats }>({
    home: { ...props.game.stats.home },
    away: { ...props.game.stats.away },
});

const state = ref<'idle' | 'pending' | 'saving' | 'saved' | 'error'>('idle');
let timer: ReturnType<typeof setTimeout> | null = null;

// Follow the server (another narrator, or our own echo) unless a change is waiting to go out.
watch(
    () => props.game.stats,
    (stats) => {
        if (state.value === 'pending' || state.value === 'saving') {
            return;
        }

        Object.assign(local.home, stats.home);
        Object.assign(local.away, stats.away);
    },
    { deep: true },
);

const max = (key: StatKey) => (key === 'possession' ? 100 : 99);

function save() {
    timer = null;
    router.put(
        statsRoute(props.game.id).url,
        { home: { ...local.home }, away: { ...local.away, possession: 100 - local.home.possession } },
        {
            preserveScroll: true,
            preserveState: true,
            only: ['game'],
            onStart: () => (state.value = 'saving'),
            onError: () => (state.value = 'error'),
            onSuccess: () => (state.value = timer ? 'pending' : 'saved'),
        },
    );
}

function schedule() {
    state.value = 'pending';

    if (timer) {
        clearTimeout(timer);
    }

    timer = setTimeout(save, 700);
}

function set(side: Side, key: StatKey, value: number) {
    const clamped = Math.max(0, Math.min(max(key), Math.round(Number.isFinite(value) ? value : 0)));

    if (key === 'possession') {
        if (side === 'away') {
            local.home.possession = 100 - clamped;
        } else {
            local.home.possession = clamped;
        }

        local.away.possession = 100 - local.home.possession;
    } else {
        local[side][key] = clamped;
    }

    schedule();
}

onBeforeUnmount(() => {
    if (timer) {
        clearTimeout(timer);
        save();
    }
});

const status = computed(
    () =>
        ({
            idle: 'Alterações são salvas sozinhas.',
            pending: 'Salvando em instantes…',
            saving: 'Salvando…',
            saved: 'Salvo e enviado ao site.',
            error: 'Não foi possível salvar. Confira os valores.',
        })[state.value],
);
</script>

<template>
    <section class="rounded-xl border bg-card" aria-labelledby="stats-title">
        <header class="flex items-center justify-between gap-3 border-b p-4">
            <h2 id="stats-title" class="font-semibold">Estatísticas</h2>
            <p class="text-xs" :class="state === 'error' ? 'text-destructive' : 'text-muted-foreground'" aria-live="polite">{{ status }}</p>
        </header>

        <div class="grid grid-cols-[1fr_auto_1fr] items-center gap-x-2 gap-y-1 px-4 pt-3 pb-1 text-xs text-muted-foreground">
            <span class="flex items-center gap-1.5"><TeamCrest :team="game.home_team" class="h-4 w-3.5" />{{ game.home_team.short_name }}</span>
            <span />
            <span class="flex items-center justify-end gap-1.5">{{ game.away_team.short_name }}<TeamCrest :team="game.away_team" class="h-4 w-3.5" /></span>
        </div>

        <ul class="divide-y">
            <li v-for="key in STAT_KEYS" :key="key" class="grid grid-cols-[1fr_auto_1fr] items-center gap-2 px-4 py-2">
                <div v-for="side in ['home', 'away'] as const" :key="side" :class="['flex items-center gap-1', side === 'away' ? 'order-3 justify-end' : 'order-1']">
                    <button
                        type="button"
                        class="grid size-7 place-items-center rounded-md border text-muted-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none disabled:opacity-40"
                        :aria-label="`Diminuir ${STAT_LABELS[key]} de ${game[`${side}_team`].name}`"
                        :disabled="local[side][key] <= 0"
                        @click="set(side, key, local[side][key] - 1)"
                    >
                        <Minus class="size-3.5" />
                    </button>
                    <input
                        :value="local[side][key]"
                        type="number"
                        inputmode="numeric"
                        min="0"
                        :max="max(key)"
                        :aria-label="`${STAT_LABELS[key]} de ${game[`${side}_team`].name}`"
                        class="h-7 w-11 rounded-md border border-transparent bg-transparent text-center font-display text-lg font-bold tabular-nums outline-none [appearance:textfield] hover:border-input focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 [&::-webkit-inner-spin-button]:appearance-none"
                        @change="set(side, key, Number(($event.target as HTMLInputElement).value))"
                    />
                    <button
                        type="button"
                        class="grid size-7 place-items-center rounded-md border text-muted-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none disabled:opacity-40"
                        :aria-label="`Aumentar ${STAT_LABELS[key]} de ${game[`${side}_team`].name}`"
                        :disabled="local[side][key] >= max(key)"
                        @click="set(side, key, local[side][key] + 1)"
                    >
                        <Plus class="size-3.5" />
                    </button>
                </div>
                <span class="order-2 min-w-24 text-center text-xs text-muted-foreground">
                    {{ STAT_LABELS[key] }}<template v-if="key === 'possession'"> (%)</template>
                </span>
            </li>
        </ul>
    </section>
</template>
