<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { useEchoPublic } from '@laravel/echo-vue';
import { Bell, Trophy, Users } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Checkbox } from '@/components/ui/checkbox';
import { percent } from '@/lib/fan';
import { interactions as interactionsRoute } from '@/routes/admin/games';
import type { FanInteractions, GamePayload, GoalAlerts } from '@/types';

const props = defineProps<{
    game: GamePayload;
    interactions: FanInteractions;
    goalAlerts: GoalAlerts;
}>();

// Counts arrive live, so the narrator can read them on air.
const tallies = ref<FanInteractions>(props.interactions);
watch(
    () => props.interactions,
    (value) => (tallies.value = value),
);
useEchoPublic<{ interactions: FanInteractions }>(
    `games.${props.game.id}`,
    '.interactions.updated',
    (event) => (tallies.value = event.interactions),
);

const reactionTotal = computed(() =>
    Object.values(tallies.value.reactions).reduce(
        (sum, counts) => sum + Object.values(counts).reduce((a, b) => a + b, 0),
        0,
    ),
);

const winnerRows = computed(() => [
    {
        label: props.game.home_team.short_name,
        votes: tallies.value.winner.home,
        color: props.game.home_team.primary_color,
    },
    { label: 'Empate', votes: tallies.value.winner.draw, color: '#94a3b8' },
    {
        label: props.game.away_team.short_name,
        votes: tallies.value.winner.away,
        color: props.game.away_team.primary_color,
    },
]);

const enabled = ref(props.game.interactions_enabled);
const saving = ref(false);
watch(
    () => props.game.interactions_enabled,
    (value) => {
        if (!saving.value) enabled.value = value;
    },
);

function toggle(value: boolean | 'indeterminate') {
    const next = value === true;
    const previous = enabled.value;

    enabled.value = next;
    router.put(
        interactionsRoute(props.game.id).url,
        { interactions_enabled: next },
        {
            preserveScroll: true,
            preserveState: true,
            only: ['game'],
            onStart: () => (saving.value = true),
            onError: () => (enabled.value = previous),
            onFinish: () => (saving.value = false),
        },
    );
}
</script>

<template>
    <section class="rounded-xl border bg-card" aria-labelledby="fans-title">
        <header class="border-b p-4">
            <h2 id="fans-title" class="flex items-center gap-2 font-semibold">
                <Users class="size-4" />
                Torcida
            </h2>
        </header>

        <div class="space-y-4 p-4 text-sm">
            <label class="flex cursor-pointer items-start gap-2.5">
                <Checkbox
                    :model-value="enabled"
                    :disabled="saving"
                    class="mt-0.5"
                    @update:model-value="toggle"
                />
                <span>
                    <span class="font-medium"
                        >Enquetes e reações na página pública</span
                    >
                    <span class="block text-xs text-muted-foreground"
                        >“Quem vence?”, “Craque do jogo” (abre no 2º tempo) e
                        reações nos lances. Desligar esconde tudo e guarda os
                        votos.</span
                    >
                </span>
            </label>

            <div>
                <p
                    class="mb-2 flex items-baseline justify-between text-xs font-medium text-muted-foreground"
                >
                    Quem vence?
                    <span class="font-normal tabular-nums"
                        >{{ tallies.winner.total }} votos</span
                    >
                </p>
                <ul class="space-y-1.5">
                    <li
                        v-for="row in winnerRows"
                        :key="row.label"
                        class="grid grid-cols-[4.5rem_1fr_2.5rem] items-center gap-2"
                    >
                        <span class="truncate">{{ row.label }}</span>
                        <span class="h-2 overflow-hidden rounded-full bg-muted">
                            <span
                                class="block h-full rounded-full transition-[width] duration-500"
                                :style="{
                                    width: `${percent(row.votes, tallies.winner.total)}%`,
                                    backgroundColor: row.color,
                                }"
                            />
                        </span>
                        <span class="text-right tabular-nums"
                            >{{
                                percent(row.votes, tallies.winner.total)
                            }}%</span
                        >
                    </li>
                </ul>
            </div>

            <div v-if="tallies.mvp.top.length">
                <p
                    class="mb-2 flex items-baseline justify-between text-xs font-medium text-muted-foreground"
                >
                    <span class="flex items-center gap-1.5"
                        ><Trophy class="size-3.5" /> Craque do jogo</span
                    >
                    <span class="font-normal tabular-nums"
                        >{{ tallies.mvp.total }} votos</span
                    >
                </p>
                <ol class="space-y-1">
                    <li
                        v-for="player in tallies.mvp.top.slice(0, 3)"
                        :key="player.id"
                        class="flex justify-between gap-2"
                    >
                        <span class="truncate">{{ player.name }}</span>
                        <span class="text-muted-foreground tabular-nums"
                            >{{
                                percent(player.votes, tallies.mvp.total)
                            }}%</span
                        >
                    </li>
                </ol>
            </div>

            <p class="text-xs text-muted-foreground">
                {{ reactionTotal }}
                {{ reactionTotal === 1 ? 'reação' : 'reações' }} nos lances
            </p>
        </div>

        <p
            class="flex items-start gap-2 border-t px-4 py-3 text-xs text-muted-foreground"
        >
            <Bell class="mt-0.5 size-3.5 shrink-0" />
            <span v-if="goalAlerts.enabled">
                {{ goalAlerts.followers }}
                {{
                    goalAlerts.followers === 1
                        ? 'pessoa recebe'
                        : 'pessoas recebem'
                }}
                aviso de gol no celular. Seus gols e os da narração automática
                avisam sozinhos.
            </span>
            <span v-else>
                Aviso de gol no celular desligado: faltam as chaves VAPID no
                servidor (<code>php artisan push:keys</code>).
            </span>
        </p>
    </section>
</template>
