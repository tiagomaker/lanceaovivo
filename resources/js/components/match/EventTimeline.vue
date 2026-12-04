<script setup lang="ts">
import { CircleX, Hand, MonitorPlay, Plus, Target } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import EventReactions from '@/components/match/EventReactions.vue';
import { eventMinute, isGoal } from '@/lib/match';
import type { GameEvent, GamePayload, Team } from '@/types';

const props = defineProps<{
    game: GamePayload;
    /** Reactions from the public; omitted, the timeline is read-only. */
    reactions?: Record<string, Record<string, number>>;
    myReactions?: string[];
    emojis?: Record<string, string>;
}>();

const emit = defineEmits<{ react: [eventId: number, emoji: string] }>();

const mine = computed(() => new Set(props.myReactions ?? []));

// Narration lines and whistles stay clean; reactions go under the real lances.
function reactable(event: GameEvent): boolean {
    return (
        !!props.emojis &&
        props.game.interactions_enabled &&
        event.type !== 'comment' &&
        event.type !== 'whistle'
    );
}

const SOURCE_NAMES: Record<string, string> = {
    espn: 'ESPN',
    ge: 'ge',
    uol: 'UOL',
    terra: 'Terra',
};

// Credit the sites the automatic narration came from.
const sources = computed(() => [
    ...new Set(
        props.game.events
            .map((e) => e.source)
            .filter((s): s is string => !!s)
            .map((s) => SOURCE_NAMES[s] ?? s),
    ),
]);

// Highlight only what arrives after the page was opened.
const seen = ref(new Set(props.game.events.map((e) => e.id)));
const fresh = ref(new Set<number>());

watch(
    () => props.game.events.map((e) => e.id),
    (ids) => {
        const arrived = ids.filter((id) => !seen.value.has(id));

        if (arrived.length === 0) {
            return;
        }

        arrived.forEach((id) => seen.value.add(id));
        fresh.value = new Set(arrived);
    },
);

/** Score right after each goal, walking the match in order. */
const runningScore = computed(() => {
    const scores = new Map<number, string>();
    let home = 0;
    let away = 0;

    for (const event of [...props.game.events].reverse()) {
        if (!isGoal(event) || !event.team_id) {
            continue;
        }

        const forHome =
            (event.team_id === props.game.home_team.id) !==
            (event.type === 'own_goal');

        if (forHome) {
            home++;
        } else {
            away++;
        }

        scores.set(event.id, `${home}–${away}`);
    }

    return scores;
});

function teamOf(event: GameEvent): Team | null {
    if (event.team_id === props.game.home_team.id) {
        return props.game.home_team;
    }

    if (event.team_id === props.game.away_team.id) {
        return props.game.away_team;
    }

    return null;
}

function goalTitle(event: GameEvent): string {
    if (event.type === 'own_goal') {
        return 'Gol contra';
    }

    return event.type === 'penalty_goal' ? 'Gol de pênalti' : 'Gol';
}

const icons = {
    chance: Target,
    save: Hand,
    var: MonitorPlay,
    injury: Plus,
    penalty_missed: CircleX,
} as const;

function iconFor(event: GameEvent) {
    return icons[event.type as keyof typeof icons] ?? null;
}
</script>

<template>
    <section aria-labelledby="timeline-title">
        <h2 id="timeline-title" class="sr-only">Narração lance a lance</h2>

        <p
            v-if="game.events.length === 0"
            class="rounded-xl border border-dashed border-white/15 px-5 py-10 text-center text-chalk/70"
        >
            A narração começa aqui assim que a bola rolar.
        </p>

        <ol v-else class="relative">
            <li
                v-for="event in game.events"
                :key="event.id"
                :class="{ 'event-new': fresh.has(event.id) }"
                class="rounded-lg"
            >
                <!-- Whistle: period separator -->
                <div
                    v-if="event.type === 'whistle'"
                    class="flex items-center gap-3 py-4"
                >
                    <span class="h-px flex-1 bg-white/15" />
                    <span
                        class="flex items-center gap-2 text-sm font-medium text-flood"
                    >
                        <svg
                            viewBox="0 0 24 24"
                            class="size-4"
                            aria-hidden="true"
                        >
                            <path
                                d="M3 11a5 5 0 0 0 9.7 1.7L21 9V6h-9.5A5 5 0 0 0 3 11Z"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.8"
                                stroke-linejoin="round"
                            />
                            <circle
                                cx="8"
                                cy="11"
                                r="1.6"
                                fill="currentColor"
                            />
                        </svg>
                        {{ event.text || event.type_label }}
                    </span>
                    <span class="h-px flex-1 bg-white/15" />
                </div>

                <!-- Goal band -->
                <div
                    v-else-if="isGoal(event)"
                    class="my-2 grid grid-cols-[3.5rem_1fr] gap-3 overflow-hidden rounded-lg border-l-4 bg-flood/12 py-3 pr-4"
                    :style="{
                        borderColor: teamOf(event)?.primary_color ?? '#f2b33d',
                    }"
                >
                    <span
                        class="pt-0.5 text-right font-display text-xl font-bold text-flood"
                        >{{ eventMinute(event) }}</span
                    >
                    <div class="min-w-0">
                        <p class="flex flex-wrap items-baseline gap-x-3">
                            <span
                                class="font-display text-3xl leading-none font-black tracking-wide text-flood"
                                >GOL</span
                            >
                            <span
                                class="font-display text-2xl leading-none font-bold"
                                >{{ runningScore.get(event.id) }}</span
                            >
                            <span class="text-sm text-chalk/70"
                                >{{ goalTitle(event) }} do
                                {{ teamOf(event)?.name }}</span
                            >
                        </p>
                        <p v-if="event.player" class="mt-1.5 font-semibold">
                            {{ event.player.name
                            }}<span
                                v-if="event.related_player"
                                class="font-normal text-chalk/70"
                                >, assistência de
                                {{ event.related_player.name }}</span
                            >
                        </p>
                        <p
                            v-if="event.text"
                            class="mt-1 text-pretty wrap-anywhere text-chalk/85"
                        >
                            {{ event.text }}
                        </p>
                        <EventReactions
                            v-if="reactable(event)"
                            :emojis="emojis!"
                            :counts="reactions?.[event.id]"
                            :mine="mine"
                            :event-id="event.id"
                            @toggle="(emoji) => emit('react', event.id, emoji)"
                        />
                    </div>
                </div>

                <!-- Everything else -->
                <div
                    v-else
                    class="grid grid-cols-[3.5rem_1fr] gap-3 border-b border-white/[0.07] py-3.5 pr-2"
                >
                    <span
                        class="pt-0.5 text-right font-display text-lg font-bold text-chalk/60"
                    >
                        {{ eventMinute(event) }}
                    </span>
                    <div class="min-w-0">
                        <p
                            v-if="event.type !== 'comment'"
                            class="mb-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm font-semibold"
                        >
                            <span
                                v-if="
                                    [
                                        'yellow_card',
                                        'second_yellow',
                                        'red_card',
                                    ].includes(event.type)
                                "
                                class="relative inline-flex h-4 w-5"
                                aria-hidden="true"
                            >
                                <span
                                    v-if="event.type === 'second_yellow'"
                                    class="absolute top-0 left-0 h-4 w-3 -rotate-6 rounded-[2px] bg-card-yellow"
                                />
                                <span
                                    class="absolute top-0 h-4 w-3 rotate-6 rounded-[2px]"
                                    :class="[
                                        event.type === 'yellow_card'
                                            ? 'left-0.5 bg-card-yellow'
                                            : 'left-1.5 bg-card-red',
                                    ]"
                                />
                            </span>
                            <span
                                v-else-if="event.type === 'substitution'"
                                class="inline-flex flex-col text-[10px] leading-[8px]"
                                aria-hidden="true"
                            >
                                <span class="text-emerald-300">▲</span>
                                <span class="text-card-red">▼</span>
                            </span>
                            <component
                                :is="iconFor(event)"
                                v-else-if="iconFor(event)"
                                class="size-4 text-flood"
                                aria-hidden="true"
                            />

                            <span>{{ event.type_label }}</span>
                            <span
                                v-if="teamOf(event)"
                                class="inline-flex items-center gap-1.5 font-normal text-chalk/60"
                            >
                                <span
                                    class="size-2 rounded-full"
                                    :style="{
                                        backgroundColor:
                                            teamOf(event)!.primary_color,
                                    }"
                                />
                                {{ teamOf(event)!.short_name }}
                            </span>
                        </p>

                        <p v-if="event.type === 'substitution'" class="text-sm">
                            Entra
                            <strong class="font-semibold">{{
                                event.player?.name ?? '—'
                            }}</strong
                            >, sai
                            <strong class="font-semibold">{{
                                event.related_player?.name ?? '—'
                            }}</strong>
                        </p>
                        <p v-else-if="event.player" class="text-sm font-medium">
                            {{ event.player.name }}
                        </p>

                        <p
                            v-if="event.text"
                            class="text-pretty wrap-anywhere text-chalk/85"
                            :class="{ 'mt-1': event.type !== 'comment' }"
                        >
                            {{ event.text }}
                        </p>
                        <EventReactions
                            v-if="reactable(event)"
                            :emojis="emojis!"
                            :counts="reactions?.[event.id]"
                            :mine="mine"
                            :event-id="event.id"
                            @toggle="(emoji) => emit('react', event.id, emoji)"
                        />
                    </div>
                </div>
            </li>
        </ol>

        <p v-if="sources.length" class="mt-4 text-xs text-chalk/50">
            Parte da narração com dados de {{ sources.join(', ') }}.
        </p>
    </section>
</template>
