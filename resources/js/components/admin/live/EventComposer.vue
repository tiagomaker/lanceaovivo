<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { X } from '@lucide/vue';
import { computed, nextTick, reactive, ref, watch } from 'vue';
import NativeSelect from '@/components/admin/NativeSelect.vue';
import InputError from '@/components/InputError.vue';
import TeamCrest from '@/components/match/TeamCrest.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useMatchClock } from '@/composables/useMatchClock';
import { byPosition, eventMinute } from '@/lib/match';
import { cn } from '@/lib/utils';
import { store, update } from '@/routes/admin/games/events';
import type {
    EventTypeCode,
    GameEvent,
    GamePayload,
    Option,
    Player,
    Side,
} from '@/types';

const props = defineProps<{
    game: GamePayload;
    rosters: Record<Side, Player[]>;
    eventTypes: Option<EventTypeCode>[];
    editing: GameEvent | null;
}>();

const emit = defineEmits<{ done: [] }>();

const TEAM_REQUIRED: EventTypeCode[] = [
    'goal',
    'penalty_goal',
    'own_goal',
    'penalty_missed',
    'yellow_card',
    'second_yellow',
    'red_card',
    'substitution',
];

/** What the two player fields mean for each kind of lance. */
const PLAYER_FIELDS: Partial<Record<EventTypeCode, [string, string | null]>> = {
    goal: ['Autor do gol', 'Assistência'],
    penalty_goal: ['Cobrador', null],
    own_goal: ['Quem fez contra', null],
    penalty_missed: ['Cobrador', null],
    yellow_card: ['Jogador', null],
    second_yellow: ['Jogador', null],
    red_card: ['Jogador', null],
    substitution: ['Entra', 'Sai'],
    chance: ['Jogador', null],
    save: ['Goleiro', null],
    injury: ['Jogador', null],
    comment: ['Jogador citado', null],
};

/** Accent dot per type, echoing the public timeline. */
const TYPE_DOT: Partial<Record<EventTypeCode, string>> = {
    goal: 'bg-turf',
    penalty_goal: 'bg-turf',
    own_goal: 'bg-turf',
    yellow_card: 'bg-card-yellow',
    second_yellow: 'bg-card-yellow',
    red_card: 'bg-card-red',
};

type FormState = {
    type: EventTypeCode;
    team_id: number | '';
    player_id: number | '';
    related_player_id: number | '';
    minute: number | '';
    extra_minute: number | '';
    text: string;
};

const blank = (): FormState => ({
    type: 'comment',
    team_id: '',
    player_id: '',
    related_player_id: '',
    minute: '',
    extra_minute: '',
    text: '',
});

const form = reactive<FormState>(blank());
const errors = ref<Record<string, string>>({});
const processing = ref(false);
const textarea = ref<HTMLTextAreaElement | null>(null);

const clock = useMatchClock(() => props.game);

watch(
    () => props.editing,
    (event) => {
        errors.value = {};

        if (!event) {
            Object.assign(form, blank());

            return;
        }

        Object.assign(form, {
            type: event.type,
            team_id: event.team_id ?? '',
            player_id: event.player?.id ?? '',
            related_player_id: event.related_player?.id ?? '',
            minute: event.minute,
            extra_minute: event.extra_minute ?? '',
            text: event.text,
        });
        nextTick(() => textarea.value?.focus());
    },
);

const isWhistle = computed(() => form.type === 'whistle');
const side = computed<Side | null>(() =>
    form.team_id === props.game.home_team.id
        ? 'home'
        : form.team_id === props.game.away_team.id
          ? 'away'
          : null,
);
const labels = computed(() => PLAYER_FIELDS[form.type] ?? null);
const teamRequired = computed(() => TEAM_REQUIRED.includes(form.type));

/** Players of the chosen team, split as the lineup has them. */
const groups = computed(() => {
    if (!side.value) {
        return [];
    }

    const lineup = props.game.lineups[side.value];
    const used = new Set(
        [...lineup.starters, ...lineup.bench].map((p) => p.id),
    );
    const rest = props.rosters[side.value]
        .filter((p) => !used.has(p.id))
        .sort(byPosition);

    return [
        { label: 'Titulares', players: lineup.starters },
        { label: 'Reservas', players: lineup.bench },
        { label: used.size ? 'Fora da súmula' : 'Elenco', players: rest },
    ].filter((g) => g.players.length);
});

function chooseType(type: EventTypeCode) {
    form.type = type;

    if (!PLAYER_FIELDS[type]?.[1]) {
        form.related_player_id = '';
    }
}

function chooseTeam(id: number | '') {
    if (form.team_id === id) {
        return;
    }

    form.team_id = id;
    form.player_id = '';
    form.related_player_id = '';
}

/** Quick start from the scoreboard buttons: type plus team, then the narrator picks the player. */
function preset(type: EventTypeCode, teamSide: Side) {
    emit('done');
    Object.assign(form, blank(), {
        type,
        team_id: props.game[`${teamSide}_team`].id,
    });
    errors.value = {};
}

defineExpose({ preset });

const placeholder = computed(() =>
    form.type === 'comment'
        ? 'Descreva o lance como se estivesse no rádio.'
        : 'Em branco, o texto é escrito automaticamente a partir do lance.',
);

function submit() {
    const payload = {
        type: form.type,
        team_id: form.team_id || null,
        player_id: form.player_id || null,
        related_player_id: form.related_player_id || null,
        minute: form.minute === '' ? null : form.minute,
        extra_minute: form.extra_minute === '' ? null : form.extra_minute,
        text: form.text.trim() || null,
    };

    const options = {
        preserveScroll: true,
        preserveState: true,
        onStart: () => (processing.value = true),
        onFinish: () => (processing.value = false),
        onError: (e: Record<string, string>) => (errors.value = e),
        onSuccess: () => {
            errors.value = {};
            const keep = { type: form.type, team_id: form.team_id };
            Object.assign(
                form,
                blank(),
                props.editing ? {} : form.type === 'comment' ? {} : keep,
            );
            emit('done');
        },
    };

    if (props.editing) {
        router.put(
            update({ game: props.game.id, event: props.editing.id }).url,
            payload,
            options,
        );
    } else {
        router.post(store(props.game.id).url, payload, options);
    }
}

function onKeydown(e: KeyboardEvent) {
    if ((e.metaKey || e.ctrlKey) && e.key === 'Enter') {
        e.preventDefault();
        submit();
    }
}
</script>

<template>
    <form
        class="space-y-4 rounded-xl border bg-card p-4 sm:p-5"
        :class="editing && 'ring-2 ring-primary/60'"
        aria-labelledby="composer-title"
        @submit.prevent="submit"
        @keydown="onKeydown"
    >
        <div class="flex items-center justify-between gap-3">
            <h2 id="composer-title" class="font-semibold">
                <template v-if="editing"
                    >Editando lance de {{ eventMinute(editing) }}</template
                >
                <template v-else>Novo lance</template>
            </h2>
            <Button
                v-if="editing"
                type="button"
                variant="ghost"
                size="sm"
                @click="emit('done')"
            >
                <X class="size-4" />
                Cancelar edição
            </Button>
            <span v-else class="text-sm text-muted-foreground tabular-nums"
                >Relógio: {{ clock.label.value }}</span
            >
        </div>

        <fieldset v-if="!isWhistle">
            <legend class="sr-only">Tipo de lance</legend>
            <div class="flex flex-wrap gap-1.5">
                <button
                    v-for="t in eventTypes"
                    :key="t.value"
                    type="button"
                    :aria-pressed="form.type === t.value"
                    :class="
                        cn(
                            'inline-flex h-8 items-center gap-1.5 rounded-full border px-3 text-sm transition-colors focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none',
                            form.type === t.value
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'border-border bg-background hover:bg-accent',
                        )
                    "
                    @click="chooseType(t.value)"
                >
                    <span
                        v-if="TYPE_DOT[t.value]"
                        class="size-2 rounded-full"
                        :class="TYPE_DOT[t.value]"
                        aria-hidden="true"
                    />
                    {{ t.label }}
                </button>
            </div>
        </fieldset>
        <p v-else class="text-sm text-muted-foreground">
            Apito do árbitro: só o minuto e o texto podem mudar.
        </p>
        <InputError :message="errors.type" />

        <fieldset v-if="!isWhistle" class="space-y-2">
            <legend class="text-sm font-medium">
                Time
                <span
                    v-if="!teamRequired"
                    class="font-normal text-muted-foreground"
                    >(opcional)</span
                >
                <span
                    v-if="form.type === 'own_goal'"
                    class="font-normal text-muted-foreground"
                    >, o do jogador que errou</span
                >
            </legend>
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-[1fr_1fr_auto]">
                <button
                    v-for="s in ['home', 'away'] as const"
                    :key="s"
                    type="button"
                    :aria-pressed="side === s"
                    :class="
                        cn(
                            'flex min-w-0 items-center gap-2 rounded-lg border px-3 py-2 text-left text-sm font-medium transition-colors focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none',
                            side === s
                                ? 'border-primary bg-primary/10'
                                : 'hover:bg-accent',
                        )
                    "
                    @click="chooseTeam(game[`${s}_team`].id)"
                >
                    <TeamCrest
                        :team="game[`${s}_team`]"
                        class="h-6 w-5 shrink-0"
                    />
                    <span class="truncate">{{ game[`${s}_team`].name }}</span>
                </button>
                <button
                    v-if="!teamRequired"
                    type="button"
                    :aria-pressed="!side"
                    :class="
                        cn(
                            'col-span-2 rounded-lg border px-3 py-2 text-sm transition-colors focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none sm:col-span-1',
                            !side
                                ? 'border-primary bg-primary/10 font-medium'
                                : 'text-muted-foreground hover:bg-accent',
                        )
                    "
                    @click="chooseTeam('')"
                >
                    Nenhum
                </button>
            </div>
            <InputError :message="errors.team_id" />
        </fieldset>

        <div
            v-if="!isWhistle && labels && side"
            class="grid gap-3 sm:grid-cols-2"
        >
            <div class="grid gap-1.5">
                <Label for="player_id">{{ labels[0] }}</Label>
                <NativeSelect
                    id="player_id"
                    v-model="form.player_id"
                    :aria-invalid="!!errors.player_id"
                >
                    <option value="">Não informar</option>
                    <optgroup
                        v-for="g in groups"
                        :key="g.label"
                        :label="g.label"
                    >
                        <option
                            v-for="p in g.players"
                            :key="p.id"
                            :value="p.id"
                            :disabled="p.id === form.related_player_id"
                        >
                            {{ p.number }}. {{ p.name }}
                        </option>
                    </optgroup>
                </NativeSelect>
                <InputError :message="errors.player_id" />
            </div>
            <div v-if="labels[1]" class="grid gap-1.5">
                <Label for="related_player_id">{{ labels[1] }}</Label>
                <NativeSelect
                    id="related_player_id"
                    v-model="form.related_player_id"
                    :disabled="!form.player_id"
                    :aria-invalid="!!errors.related_player_id"
                >
                    <option value="">Não informar</option>
                    <optgroup
                        v-for="g in groups"
                        :key="g.label"
                        :label="g.label"
                    >
                        <option
                            v-for="p in g.players"
                            :key="p.id"
                            :value="p.id"
                            :disabled="p.id === form.player_id"
                        >
                            {{ p.number }}. {{ p.name }}
                        </option>
                    </optgroup>
                </NativeSelect>
                <InputError :message="errors.related_player_id" />
            </div>
        </div>

        <div class="grid gap-1.5">
            <Label for="text">Narração</Label>
            <textarea
                id="text"
                ref="textarea"
                v-model="form.text"
                rows="3"
                maxlength="1000"
                :placeholder="placeholder"
                :aria-invalid="!!errors.text"
                class="min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive md:text-sm dark:bg-input/30"
            />
            <InputError :message="errors.text" />
        </div>

        <div class="flex flex-wrap items-end justify-between gap-3">
            <div class="flex items-end gap-2">
                <div class="grid gap-1.5">
                    <Label for="minute">Minuto</Label>
                    <Input
                        id="minute"
                        v-model.number="form.minute"
                        type="number"
                        min="0"
                        max="130"
                        inputmode="numeric"
                        class="w-24"
                        :placeholder="editing ? '' : 'Agora'"
                    />
                </div>
                <span class="pb-2 text-muted-foreground" aria-hidden="true"
                    >+</span
                >
                <div class="grid gap-1.5">
                    <Label for="extra_minute" class="sr-only">Acréscimo</Label>
                    <Input
                        id="extra_minute"
                        v-model.number="form.extra_minute"
                        type="number"
                        min="1"
                        max="30"
                        inputmode="numeric"
                        class="w-24"
                        placeholder="Acrésc."
                        aria-label="Minutos de acréscimo"
                    />
                </div>
            </div>
            <div class="flex items-center gap-3">
                <span class="hidden text-xs text-muted-foreground md:inline"
                    >Ctrl + Enter publica</span
                >
                <Button type="submit" :disabled="processing">
                    {{ editing ? 'Salvar lance' : 'Publicar lance' }}
                </Button>
            </div>
        </div>
        <InputError :message="errors.minute ?? errors.extra_minute" />
    </form>
</template>
