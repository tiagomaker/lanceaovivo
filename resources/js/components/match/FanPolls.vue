<script setup lang="ts">
import { Trophy, Users } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import TeamCrest from '@/components/match/TeamCrest.vue';
import { percent } from '@/lib/fan';
import type {
    FanChoices,
    FanInteractions,
    GamePayload,
    Player,
    WinnerChoice,
} from '@/types';

const props = defineProps<{
    game: GamePayload;
    interactions: FanInteractions;
    mine: FanChoices;
    error: string | null;
    busy: boolean;
}>();

const emit = defineEmits<{
    winner: [choice: WinnerChoice];
    mvp: [playerId: number];
}>();

const finished = computed(() => props.game.status === 'finished');
const winnerOpen = computed(() => !finished.value);
const mvpOpen = computed(() =>
    ['second_half', 'finished'].includes(props.game.status),
);

const winnerOptions = computed(() => [
    {
        id: 'home' as const,
        label: props.game.home_team.short_name,
        team: props.game.home_team,
    },
    { id: 'draw' as const, label: 'Empate', team: null },
    {
        id: 'away' as const,
        label: props.game.away_team.short_name,
        team: props.game.away_team,
    },
]);

// Results show once you voted, or when voting is over.
const showWinnerResults = computed(
    () => props.mine.winner !== null || !winnerOpen.value,
);

/** Starters and the substitutes that came on. */
const candidates = computed(() => {
    const entered = new Set(
        props.game.events
            .filter((e) => e.type === 'substitution' && e.player)
            .map((e) => e.player!.id),
    );

    return (['home', 'away'] as const).map((side) => {
        const lineup = props.game.lineups[side];

        return {
            team: side === 'home' ? props.game.home_team : props.game.away_team,
            players: [
                ...lineup.starters,
                ...lineup.bench.filter((p) => entered.has(p.id)),
            ] as Player[],
        };
    });
});

const picked = ref<string>(props.mine.mvp ? String(props.mine.mvp) : '');
watch(
    () => props.mine.mvp,
    (value) => (picked.value = value ? String(value) : picked.value),
);

const teamColor = (teamId: number) =>
    teamId === props.game.home_team.id
        ? props.game.home_team.primary_color
        : props.game.away_team.primary_color;
</script>

<template>
    <section
        v-if="game.interactions_enabled"
        aria-labelledby="torcida-title"
        class="space-y-8"
    >
        <h2 id="torcida-title" class="sr-only">Torcida</h2>

        <!-- Quem vence? -->
        <div v-if="winnerOpen || interactions.winner.total > 0">
            <h3
                class="mb-3 flex items-center gap-2 font-display text-xl font-bold"
            >
                <Users class="size-5 text-flood" aria-hidden="true" />
                {{ winnerOpen ? 'Quem vence?' : 'A torcida apostou' }}
            </h3>

            <div
                class="grid grid-cols-3 gap-2"
                role="group"
                aria-label="Quem vence?"
            >
                <button
                    v-for="option in winnerOptions"
                    :key="option.id"
                    type="button"
                    :disabled="!winnerOpen || busy"
                    :aria-pressed="mine.winner === option.id"
                    class="relative flex min-h-16 flex-col items-center justify-center gap-1 overflow-hidden rounded-xl border px-2 py-2.5 text-sm font-semibold transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-flood disabled:cursor-default"
                    :class="
                        mine.winner === option.id
                            ? 'border-flood bg-flood/10'
                            : 'border-white/12 hover:border-white/30 disabled:hover:border-white/12'
                    "
                    @click="emit('winner', option.id)"
                >
                    <span
                        v-if="showWinnerResults"
                        class="absolute inset-x-0 bottom-0 bg-white/[0.07] transition-[height] duration-500"
                        :style="{
                            height: `${percent(interactions.winner[option.id], interactions.winner.total)}%`,
                        }"
                        aria-hidden="true"
                    />
                    <span class="relative flex items-center gap-1.5">
                        <TeamCrest
                            v-if="option.team"
                            :team="option.team"
                            class="h-5 w-4"
                        />
                        <span class="truncate">{{ option.label }}</span>
                    </span>
                    <span
                        v-if="showWinnerResults"
                        class="relative font-display text-2xl leading-none font-black tabular-nums"
                        >{{
                            percent(
                                interactions.winner[option.id],
                                interactions.winner.total,
                            )
                        }}%</span
                    >
                </button>
            </div>
            <p class="mt-2 text-xs text-chalk/55">
                {{ interactions.winner.total }}
                {{ interactions.winner.total === 1 ? 'voto' : 'votos' }}
                <template v-if="winnerOpen && mine.winner">
                    · dá para mudar até o apito final</template
                >
                <template v-else-if="winnerOpen">
                    · vote para ver o resultado</template
                >
            </p>
        </div>

        <!-- Craque do jogo -->
        <div>
            <h3
                class="mb-3 flex items-center gap-2 font-display text-xl font-bold"
            >
                <Trophy class="size-5 text-flood" aria-hidden="true" />
                Craque do jogo
            </h3>

            <p v-if="!mvpOpen" class="text-sm text-chalk/60">
                A votação abre no segundo tempo.
            </p>

            <template v-else>
                <form
                    class="flex gap-2"
                    @submit.prevent="picked && emit('mvp', Number(picked))"
                >
                    <label for="mvp-player" class="sr-only"
                        >Escolha o craque do jogo</label
                    >
                    <select
                        id="mvp-player"
                        v-model="picked"
                        class="h-11 min-w-0 flex-1 rounded-lg border border-white/15 bg-pitch-deep px-3 text-sm text-chalk focus-visible:outline-2 focus-visible:outline-flood"
                    >
                        <option value="" disabled>Escolha um jogador</option>
                        <optgroup
                            v-for="group in candidates"
                            :key="group.team.id"
                            :label="group.team.name"
                        >
                            <option
                                v-for="player in group.players"
                                :key="player.id"
                                :value="String(player.id)"
                            >
                                {{ player.number }} · {{ player.name }}
                            </option>
                        </optgroup>
                    </select>
                    <button
                        type="submit"
                        :disabled="!picked || busy"
                        class="h-11 shrink-0 rounded-lg bg-flood px-4 font-display text-lg font-bold text-pitch-deep transition-colors hover:bg-flood/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-flood disabled:opacity-50"
                    >
                        {{
                            mine.mvp && String(mine.mvp) === picked
                                ? 'Votado'
                                : mine.mvp
                                  ? 'Mudar voto'
                                  : 'Votar'
                        }}
                    </button>
                </form>

                <ol v-if="interactions.mvp.top.length" class="mt-4 space-y-2.5">
                    <li
                        v-for="(player, index) in interactions.mvp.top"
                        :key="player.id"
                        class="text-sm"
                    >
                        <div class="mb-1 flex items-baseline gap-2">
                            <span
                                class="w-4 text-right font-display font-bold text-chalk/50"
                                >{{ index + 1 }}</span
                            >
                            <span
                                class="min-w-0 flex-1 truncate"
                                :class="{
                                    'font-semibold text-flood':
                                        mine.mvp === player.id,
                                }"
                                >{{ player.name }}</span
                            >
                            <span class="text-chalk/70 tabular-nums"
                                >{{
                                    percent(
                                        player.votes,
                                        interactions.mvp.total,
                                    )
                                }}%</span
                            >
                        </div>
                        <div
                            class="ml-6 h-1.5 overflow-hidden rounded-full bg-white/[0.07]"
                        >
                            <div
                                class="h-full rounded-full transition-[width] duration-500"
                                :style="{
                                    width: `${percent(player.votes, interactions.mvp.total)}%`,
                                    backgroundColor: teamColor(player.team_id),
                                }"
                            />
                        </div>
                    </li>
                </ol>
                <p class="mt-2 text-xs text-chalk/55">
                    {{ interactions.mvp.total }}
                    {{ interactions.mvp.total === 1 ? 'voto' : 'votos' }}
                </p>
            </template>
        </div>

        <p
            v-if="error"
            class="text-sm text-card-red"
            role="alert"
            aria-live="assertive"
        >
            {{ error }}
        </p>
    </section>
</template>
