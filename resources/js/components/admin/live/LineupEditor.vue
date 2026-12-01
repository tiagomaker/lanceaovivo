<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Star } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import NativeSelect from '@/components/admin/NativeSelect.vue';
import InputError from '@/components/InputError.vue';
import TeamCrest from '@/components/match/TeamCrest.vue';
import { Button } from '@/components/ui/button';
import { byPosition } from '@/lib/match';
import { cn } from '@/lib/utils';
import { lineup as lineupRoute } from '@/routes/admin/games';
import type { GamePayload, Option, Player, PositionCode, Side } from '@/types';

type Role = 'starter' | 'bench' | 'out';

const props = defineProps<{
    game: GamePayload;
    side: Side;
    roster: Player[];
    formations: string[];
    positions: Option<PositionCode>[];
}>();

const team = computed(() => props.game[`${props.side}_team`]);
const published = computed(() => props.game.lineups[props.side]);

const formation = ref('');
const roles = ref<Record<number, Role>>({});
const captainId = ref<number | null>(null);
const dirty = ref(false);
const processing = ref(false);
const errors = ref<Record<string, string>>({});

function reset() {
    formation.value = props.game[`${props.side}_formation`];
    const next: Record<number, Role> = {};
    props.roster.forEach((p) => (next[p.id] = 'out'));
    published.value.starters.forEach((p) => (next[p.id] = 'starter'));
    published.value.bench.forEach((p) => (next[p.id] = 'bench'));
    roles.value = next;
    captainId.value =
        published.value.starters.find((p) => p.is_captain)?.id ?? null;
    dirty.value = false;
    errors.value = {};
}

reset();

// Another narrator may publish the same lineup; only follow the server while nothing is being edited here.
watch(
    () => [
        published.value,
        props.game[`${props.side}_formation`],
        props.roster,
    ],
    () => !dirty.value && reset(),
);

const positionLabel = computed(() =>
    Object.fromEntries(props.positions.map((p) => [p.value, p.label])),
);
const sorted = computed(() => [...props.roster].sort(byPosition));
const ids = (role: Role) =>
    sorted.value.filter((p) => roles.value[p.id] === role).map((p) => p.id);
const starters = computed(() => ids('starter'));
const bench = computed(() => ids('bench'));
const hasKeeper = computed(() =>
    sorted.value.some(
        (p) => roles.value[p.id] === 'starter' && p.position === 'GK',
    ),
);
const isPublished = computed(() => published.value.starters.length > 0);

function setRole(player: Player, role: Role) {
    const current = roles.value[player.id];

    if (
        current !== role &&
        ((role === 'starter' && starters.value.length >= 11) ||
            (role === 'bench' && bench.value.length >= 15))
    ) {
        return;
    }

    roles.value = { ...roles.value, [player.id]: role };

    if (role !== 'starter' && captainId.value === player.id) {
        captainId.value = null;
    }

    dirty.value = true;
}

function toggleCaptain(player: Player) {
    captainId.value = captainId.value === player.id ? null : player.id;
    dirty.value = true;
}

const ROLES: { value: Role; label: string; short: string }[] = [
    { value: 'starter', label: 'Titular', short: 'T' },
    { value: 'bench', label: 'Reserva', short: 'R' },
    { value: 'out', label: 'Fora', short: '–' },
];

function publish() {
    router.put(
        lineupRoute(props.game.id).url,
        {
            side: props.side,
            formation: formation.value,
            starters: starters.value,
            bench: bench.value,
            captain_id: captainId.value,
        },
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => (processing.value = true),
            onFinish: () => (processing.value = false),
            onError: (e) => (errors.value = e),
            onSuccess: () => {
                dirty.value = false;
                errors.value = {};
            },
        },
    );
}

const firstError = computed(() => Object.values(errors.value)[0]);
</script>

<template>
    <section
        class="rounded-xl border bg-card"
        :aria-labelledby="`lineup-${side}`"
    >
        <header class="flex flex-wrap items-center gap-3 border-b p-4">
            <TeamCrest :team="team" class="h-8 w-7 shrink-0" />
            <div class="min-w-0 flex-1">
                <h3 :id="`lineup-${side}`" class="truncate font-semibold">
                    {{ team.name }}
                </h3>
                <p class="text-xs text-muted-foreground">
                    <template v-if="dirty"
                        >Alterações ainda não publicadas</template
                    >
                    <template v-else-if="isPublished"
                        >Escalação publicada no site</template
                    >
                    <template v-else>Escalação ainda não divulgada</template>
                </p>
            </div>
            <label class="flex items-center gap-2 text-sm">
                <span class="text-muted-foreground">Formação</span>
                <NativeSelect
                    v-model="formation"
                    class="w-28"
                    @change="dirty = true"
                >
                    <option v-for="f in formations" :key="f" :value="f">
                        {{ f }}
                    </option>
                </NativeSelect>
            </label>
        </header>

        <p v-if="roster.length === 0" class="p-6 text-sm text-muted-foreground">
            Este time não tem jogadores cadastrados. Cadastre o elenco em Times.
        </p>

        <ul v-else class="max-h-[28rem] divide-y overflow-y-auto">
            <li
                v-for="player in sorted"
                :key="player.id"
                class="flex items-center gap-3 px-4 py-2"
                :class="roles[player.id] === 'out' && 'text-muted-foreground'"
            >
                <span
                    class="w-6 text-right font-display text-lg font-bold tabular-nums"
                    >{{ player.number }}</span
                >
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-sm font-medium">{{
                        player.name
                    }}</span>
                    <span class="block text-xs text-muted-foreground">{{
                        positionLabel[player.position] ?? player.position
                    }}</span>
                </span>
                <button
                    v-if="roles[player.id] === 'starter'"
                    type="button"
                    :aria-pressed="captainId === player.id"
                    :aria-label="
                        captainId === player.id
                            ? `${player.name} é o capitão`
                            : `Definir ${player.name} como capitão`
                    "
                    class="rounded-md p-1.5 transition-colors hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                    @click="toggleCaptain(player)"
                >
                    <Star
                        class="size-4"
                        :class="
                            captainId === player.id
                                ? 'fill-flood text-flood'
                                : 'text-muted-foreground/50'
                        "
                    />
                </button>
                <div
                    class="inline-flex rounded-md border p-0.5"
                    role="group"
                    :aria-label="`Situação de ${player.name}`"
                >
                    <button
                        v-for="r in ROLES"
                        :key="r.value"
                        type="button"
                        :aria-pressed="roles[player.id] === r.value"
                        :disabled="
                            roles[player.id] !== r.value &&
                            ((r.value === 'starter' && starters.length >= 11) ||
                                (r.value === 'bench' && bench.length >= 15))
                        "
                        :title="r.label"
                        :class="
                            cn(
                                'h-7 rounded px-2 text-xs font-medium transition-colors focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-40',
                                roles[player.id] === r.value
                                    ? r.value === 'starter'
                                        ? 'bg-primary text-primary-foreground'
                                        : r.value === 'bench'
                                          ? 'bg-secondary text-secondary-foreground'
                                          : 'bg-muted text-foreground'
                                    : 'text-muted-foreground hover:bg-accent',
                            )
                        "
                        @click="setRole(player, r.value)"
                    >
                        <span class="hidden sm:inline">{{ r.label }}</span>
                        <span class="sm:hidden" aria-hidden="true">{{
                            r.short
                        }}</span>
                    </button>
                </div>
            </li>
        </ul>

        <footer
            class="flex flex-wrap items-center justify-between gap-3 border-t p-4"
        >
            <div class="text-sm">
                <span
                    class="font-display text-xl font-bold tabular-nums"
                    :class="
                        starters.length === 11
                            ? 'text-foreground'
                            : 'text-muted-foreground'
                    "
                >
                    {{ starters.length }}/11
                </span>
                <span class="ml-1 text-muted-foreground"
                    >titulares, {{ bench.length }} no banco</span
                >
                <p
                    v-if="starters.length === 11 && !hasKeeper"
                    class="text-xs text-muted-foreground"
                >
                    Nenhum goleiro entre os titulares.
                </p>
                <p
                    v-else-if="starters.length === 11 && !captainId"
                    class="text-xs text-muted-foreground"
                >
                    Toque na estrela para escolher o capitão.
                </p>
            </div>
            <div class="flex items-center gap-2">
                <Button
                    v-if="dirty"
                    type="button"
                    variant="ghost"
                    size="sm"
                    @click="reset"
                    >Descartar</Button
                >
                <Button
                    type="button"
                    size="sm"
                    :disabled="
                        starters.length !== 11 ||
                        processing ||
                        (!dirty && isPublished)
                    "
                    @click="publish"
                >
                    {{
                        isPublished
                            ? 'Atualizar escalação'
                            : 'Publicar escalação'
                    }}
                </Button>
            </div>
            <InputError class="w-full" :message="firstError" />
        </footer>
    </section>
</template>
