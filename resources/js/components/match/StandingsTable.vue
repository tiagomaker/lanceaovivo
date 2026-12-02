<script setup lang="ts">
import { ArrowDown, ArrowUp } from '@lucide/vue';
import { computed, ref } from 'vue';
import TeamCrest from '@/components/match/TeamCrest.vue';
import type { Standings, StandingsRow } from '@/types';

const props = defineProps<{ standings: Standings }>();

// Group competitions: the groups of this match first, the rest on demand.
const showAll = ref(false);
const multiGroup = computed(() => props.standings.groups.length > 1);
const visibleGroups = computed(() => {
    if (!multiGroup.value || showAll.value) {
        return props.standings.groups;
    }

    const mine = props.standings.groups.filter((g) => g.has_match_team);

    return mine.length ? mine : props.standings.groups.slice(0, 1);
});
const hiddenCount = computed(
    () => props.standings.groups.length - visibleGroups.value.length,
);

const crest = (row: StandingsRow) => ({
    name: row.name,
    short_name: row.short_name,
    primary_color: '#1f7a4d',
    crest_url: row.logo,
});

const resultClass = {
    win: 'bg-emerald-400/15 text-emerald-300',
    draw: 'bg-white/10 text-chalk/80',
    loss: 'bg-card-red/20 text-red-300',
} as const;

const updatedAt = computed(() =>
    new Intl.DateTimeFormat('pt-BR', {
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(props.standings.updated_at)),
);
</script>

<template>
    <section aria-labelledby="standings-title">
        <div class="mb-4 hidden items-center justify-between gap-3 lg:flex">
            <h2 id="standings-title" class="font-display text-2xl font-bold">
                Classificação
            </h2>
            <span
                v-if="standings.live"
                class="inline-flex items-center gap-1.5 rounded-full bg-card-red/15 px-2.5 py-1 text-xs font-semibold text-red-300"
            >
                <span
                    class="live-dot size-1.5 rounded-full bg-card-red"
                    aria-hidden="true"
                />
                Ao vivo
            </span>
        </div>

        <p class="mb-3 text-sm text-chalk/60">
            {{ standings.name }}
            <template v-if="standings.live">
                · posições se a rodada terminasse agora</template
            >
        </p>

        <div
            v-for="group in visibleGroups"
            :key="group.name ?? 'table'"
            class="mb-6 last:mb-0"
        >
            <h3
                v-if="group.name"
                class="mb-2 text-sm font-semibold text-chalk/80"
            >
                {{ group.name }}
            </h3>

            <div class="overflow-x-auto">
                <table class="w-full text-sm tabular-nums">
                    <caption class="sr-only">
                        {{
                            group.name
                                ? `${standings.name}, ${group.name}`
                                : standings.name
                        }}
                    </caption>
                    <thead>
                        <tr
                            class="border-b border-white/10 text-xs text-chalk/50"
                        >
                            <th scope="col" class="w-9 py-2 text-left">
                                <abbr title="Posição">#</abbr>
                            </th>
                            <th scope="col" class="py-2 text-left">Time</th>
                            <th scope="col" class="w-9 py-2 text-right">
                                <abbr title="Pontos">P</abbr>
                            </th>
                            <th scope="col" class="w-8 py-2 text-right">
                                <abbr title="Jogos">J</abbr>
                            </th>
                            <th
                                scope="col"
                                class="hidden w-8 py-2 text-right sm:table-cell"
                            >
                                <abbr title="Vitórias">V</abbr>
                            </th>
                            <th
                                scope="col"
                                class="hidden w-8 py-2 text-right sm:table-cell"
                            >
                                <abbr title="Empates">E</abbr>
                            </th>
                            <th
                                scope="col"
                                class="hidden w-8 py-2 text-right sm:table-cell"
                            >
                                <abbr title="Derrotas">D</abbr>
                            </th>
                            <th scope="col" class="w-10 py-2 text-right">
                                <abbr title="Saldo de gols">SG</abbr>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in group.rows"
                            :key="row.team_id"
                            class="border-b border-white/[0.06]"
                            :class="row.side ? 'bg-flood/10 font-semibold' : ''"
                        >
                            <td
                                class="relative py-2 pl-2.5"
                                :style="
                                    row.zone
                                        ? {
                                              boxShadow: `inset 3px 0 0 ${row.zone.color}`,
                                          }
                                        : undefined
                                "
                            >
                                <span class="inline-flex items-center gap-0.5">
                                    {{ row.rank }}
                                    <template v-if="row.change > 0">
                                        <ArrowUp
                                            class="size-3 text-emerald-300"
                                            aria-hidden="true"
                                        />
                                        <span class="sr-only"
                                            >subiu {{ row.change }}</span
                                        >
                                    </template>
                                    <template v-else-if="row.change < 0">
                                        <ArrowDown
                                            class="size-3 text-red-300"
                                            aria-hidden="true"
                                        />
                                        <span class="sr-only"
                                            >caiu {{ -row.change }}</span
                                        >
                                    </template>
                                </span>
                            </td>
                            <td class="py-2">
                                <span
                                    class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-0.5"
                                >
                                    <span
                                        class="flex min-w-0 items-center gap-2"
                                    >
                                        <TeamCrest
                                            :team="crest(row)"
                                            class="h-5 w-4 shrink-0"
                                        />
                                        <span class="truncate">{{
                                            row.name
                                        }}</span>
                                    </span>
                                    <span
                                        v-if="row.live"
                                        class="inline-flex items-center gap-1 rounded px-1.5 py-0.5 text-[11px] font-semibold"
                                        :class="resultClass[row.live.result]"
                                        :title="`Jogando agora: ${row.live.for} x ${row.live.against} contra ${row.live.opponent}, ${row.live.clock}`"
                                    >
                                        {{ row.live.for }}–{{
                                            row.live.against
                                        }}
                                        <span class="font-normal opacity-80"
                                            >{{ row.live.home ? 'x' : '@' }}
                                            {{ row.live.opponent }}</span
                                        >
                                    </span>
                                </span>
                            </td>
                            <td class="py-2 text-right font-bold">
                                {{ row.points }}
                            </td>
                            <td class="py-2 text-right text-chalk/70">
                                {{ row.played }}
                            </td>
                            <td
                                class="hidden py-2 text-right text-chalk/70 sm:table-cell"
                            >
                                {{ row.wins }}
                            </td>
                            <td
                                class="hidden py-2 text-right text-chalk/70 sm:table-cell"
                            >
                                {{ row.draws }}
                            </td>
                            <td
                                class="hidden py-2 text-right text-chalk/70 sm:table-cell"
                            >
                                {{ row.losses }}
                            </td>
                            <td class="py-2 text-right text-chalk/70">
                                {{ row.goal_diff > 0 ? '+' : ''
                                }}{{ row.goal_diff }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <button
            v-if="multiGroup && (hiddenCount > 0 || showAll)"
            type="button"
            class="mb-4 text-sm font-semibold text-flood hover:underline"
            @click="showAll = !showAll"
        >
            {{
                showAll
                    ? 'Mostrar só o grupo da partida'
                    : `Ver os outros ${hiddenCount} grupos`
            }}
        </button>

        <ul
            v-if="standings.zones.length"
            class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-chalk/60"
        >
            <li
                v-for="zone in standings.zones"
                :key="zone.label"
                class="inline-flex items-center gap-1.5"
            >
                <span
                    class="h-3 w-1 rounded-full"
                    :style="{ backgroundColor: zone.color }"
                    aria-hidden="true"
                />
                {{ zone.label }}
            </li>
        </ul>
        <p class="mt-2 text-xs text-chalk/45">
            Dados da ESPN · atualizado às {{ updatedAt }}
            <template v-if="standings.live">
                · se atualiza sozinha durante os jogos</template
            >
        </p>
    </section>
</template>
