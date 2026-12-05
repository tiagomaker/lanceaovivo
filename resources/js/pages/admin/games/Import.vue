<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Clock, CloudDownload, Link2, Radio, Search } from '@lucide/vue';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import AlertError from '@/components/AlertError.vue';
import NativeSelect from '@/components/admin/NativeSelect.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import TeamCrest from '@/components/match/TeamCrest.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { jsonRequest } from '@/lib/json';
import { formatKickoff, TIMEZONE } from '@/lib/match';
import { importMethod, index, live } from '@/routes/admin/games';
import { store as importStore } from '@/routes/admin/games/import';
import type { MatchListing, Option } from '@/types';

type ImportResult = {
    game_id: number;
    created: boolean;
    toast: { type: 'success' | 'error'; message: string };
};

const props = defineProps<{
    leagues: Option[];
    league: string;
    date: string;
    matches: MatchListing[];
    error: string | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Jogos', href: index() },
            { title: 'Buscar jogos', href: '#' },
        ],
    },
});

const selectedLeague = ref(props.league);
const selectedDate = ref(props.date);
const searching = ref(false);

function search(next?: { league?: string; date?: string }) {
    if (next?.league) selectedLeague.value = next.league;
    if (next?.date) selectedDate.value = next.date;

    router.get(
        importMethod().url,
        { league: selectedLeague.value, date: selectedDate.value },
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => (searching.value = true),
            onFinish: () => (searching.value = false),
        },
    );
}

// Yesterday, today and tomorrow in the panel's timezone.
function localDay(offset: number): string {
    const day = new Date(Date.now() + offset * 86_400_000);

    return new Intl.DateTimeFormat('en-CA', { timeZone: TIMEZONE }).format(day);
}

const shortcuts = [
    { label: 'Ontem', value: localDay(-1) },
    { label: 'Hoje', value: localDay(0) },
    { label: 'Amanhã', value: localDay(1) },
];

const leagueLabel = computed(
    () => props.leagues.find((l) => l.value === props.league)?.label ?? '',
);

const groups = computed(() => [
    {
        id: 'in',
        title: 'Rolando agora',
        items: props.matches.filter((m) => m.state === 'in'),
    },
    {
        id: 'pre',
        title: 'A seguir',
        items: props.matches.filter((m) => m.state === 'pre'),
    },
    {
        id: 'post',
        title: 'Encerrados',
        items: props.matches.filter((m) => m.state === 'post'),
    },
]);

// Click as many as you like: they wait in line and are imported one at a
// time, so the server never takes several imports at once. Each button
// shows "Na fila", then "Importando…", then "Já importado: narrar".
const queue = ref<MatchListing[]>([]);
const importing = ref<string | null>(null);
const importedNow = ref<Record<string, number>>({});
const importErrors = ref<Record<string, string>>({});

const gameIdOf = (match: MatchListing) =>
    match.game_id ?? importedNow.value[match.external_id] ?? null;
const queued = (match: MatchListing) =>
    queue.value.some((m) => m.external_id === match.external_id);
const busy = (match: MatchListing) =>
    importing.value === match.external_id || queued(match);

function importMatch(match: MatchListing) {
    if (busy(match) || gameIdOf(match)) {
        return;
    }

    delete importErrors.value[match.external_id];
    queue.value = [...queue.value, match];
    void runQueue();
}

async function runQueue() {
    if (importing.value !== null) {
        return;
    }

    while (queue.value.length) {
        const [match, ...rest] = queue.value;
        queue.value = rest;
        importing.value = match.external_id;
        await importOne(match);
    }

    importing.value = null;
}

async function importOne(match: MatchListing) {
    const id = match.external_id;

    try {
        const result = await jsonRequest<ImportResult>(
            importStore().url,
            'post',
            { external_id: id, league: match.league },
            'Não foi possível importar esse jogo agora.',
        );
        if (result) {
            importedNow.value = { ...importedNow.value, [id]: result.game_id };
            notify(result.toast);
        }
    } catch (error) {
        importErrors.value = {
            ...importErrors.value,
            [id]:
                error instanceof Error
                    ? error.message
                    : 'Não foi possível importar esse jogo agora.',
        };
    }
}

function notify(message: { type: 'success' | 'error'; message: string }) {
    if (message.type === 'error') {
        toast.error(message.message);
    } else {
        toast.success(message.message);
    }
}

// Failed imports come back as validation errors on the page.
const page = usePage();
const errors = computed(() => page.props.errors as Record<string, string>);
const can = computed(() => page.props.auth.can);

const linkUrl = ref('');
const linking = ref(false);

function importLink() {
    router.post(
        importStore().url,
        { url: linkUrl.value },
        {
            preserveScroll: true,
            onStart: () => (linking.value = true),
            onFinish: () => (linking.value = false),
        },
    );
}

const crestOf = (team: MatchListing['home']) => ({
    name: team.name,
    short_name: team.short_name,
    primary_color: '#1f7a4d',
    crest_url: team.logo,
});
</script>

<template>
    <Head title="Buscar jogos" />

    <div class="mx-auto w-full max-w-5xl space-y-8 p-4 md:p-6">
        <Heading
            title="Buscar jogos online"
            description="Importe uma partida com times, elencos e narração automática: placar, lances, escalações e estatísticas se atualizam sozinhos a cada minuto."
        />

        <div class="grid gap-4 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
            <form
                class="space-y-4 rounded-xl border bg-card p-4"
                @submit.prevent="search()"
            >
                <h2 class="flex items-center gap-2 font-semibold">
                    <Search class="size-4" />
                    Por campeonato
                </h2>
                <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_10rem]">
                    <div class="grid gap-1.5">
                        <Label for="league">Campeonato</Label>
                        <NativeSelect
                            id="league"
                            v-model="selectedLeague"
                            @change="search()"
                        >
                            <option
                                v-for="l in leagues"
                                :key="l.value"
                                :value="l.value"
                            >
                                {{ l.label }}
                            </option>
                        </NativeSelect>
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="date">Dia</Label>
                        <Input
                            id="date"
                            v-model="selectedDate"
                            type="date"
                            required
                            @change="search()"
                        />
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <Button
                        v-for="s in shortcuts"
                        :key="s.value"
                        type="button"
                        size="sm"
                        :variant="
                            s.value === props.date ? 'default' : 'outline'
                        "
                        @click="search({ date: s.value })"
                    >
                        {{ s.label }}
                    </Button>
                    <Button
                        type="submit"
                        size="sm"
                        variant="ghost"
                        class="ml-auto"
                        :disabled="searching"
                    >
                        {{ searching ? 'Buscando…' : 'Atualizar lista' }}
                    </Button>
                </div>
                <p class="text-xs text-muted-foreground">
                    Lista da ESPN. Antes das escalações saírem, o elenco
                    completo de cada time é importado.
                </p>
            </form>

            <form
                class="space-y-4 rounded-xl border bg-card p-4"
                @submit.prevent="importLink"
            >
                <h2 class="flex items-center gap-2 font-semibold">
                    <Link2 class="size-4" />
                    Por link
                </h2>
                <div class="grid gap-1.5">
                    <Label for="url">Link da página do jogo</Label>
                    <Input
                        id="url"
                        v-model="linkUrl"
                        type="url"
                        inputmode="url"
                        placeholder="https://ge.globo.com/.../jogo/..."
                        required
                        :aria-invalid="!!errors.url"
                    />
                    <InputError :message="errors.url" />
                </div>
                <Button type="submit" class="w-full" :disabled="linking">
                    <CloudDownload class="size-4" />
                    {{ linking ? 'Importando…' : 'Importar pelo link' }}
                </Button>
                <p class="text-xs text-muted-foreground">
                    Aceita a página do jogo na ESPN, no ge (tempo real), no
                    placar do UOL e no Terra (ao vivo).
                </p>
            </form>
        </div>

        <AlertError
            v-if="error"
            :errors="[error]"
            title="Não foi possível buscar a lista agora."
        />

        <p
            v-else-if="matches.length === 0"
            class="rounded-lg border border-dashed p-8 text-center text-muted-foreground"
        >
            Nenhum jogo de {{ leagueLabel }} em
            {{ formatKickoff(`${props.date}T12:00:00-03:00`, 'day') }}. Tente
            outro dia ou campeonato.
        </p>

        <template v-for="group in groups" :key="group.id">
            <section
                v-if="group.items.length"
                :aria-labelledby="`busca-${group.id}`"
            >
                <h2
                    :id="`busca-${group.id}`"
                    class="mb-3 flex items-center gap-2 text-sm font-semibold text-muted-foreground"
                >
                    <span
                        v-if="group.id === 'in'"
                        class="live-dot size-2 rounded-full bg-card-red"
                    />
                    {{ group.title }}
                    <span class="font-normal">({{ group.items.length }})</span>
                </h2>

                <ul class="divide-y overflow-hidden rounded-xl border bg-card">
                    <li
                        v-for="match in group.items"
                        :key="match.external_id"
                        class="grid grid-cols-1 items-center gap-3 p-4 sm:grid-cols-[minmax(0,1fr)_auto] sm:gap-6"
                    >
                        <div
                            class="grid min-w-0 grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-3"
                        >
                            <span
                                class="flex min-w-0 items-center justify-end gap-2 text-right font-semibold"
                            >
                                <span class="truncate">{{
                                    match.home.name
                                }}</span>
                                <TeamCrest
                                    :team="crestOf(match.home)"
                                    class="h-7 w-6 shrink-0"
                                />
                            </span>
                            <span class="min-w-16 text-center">
                                <span
                                    v-if="match.state !== 'pre'"
                                    class="block font-display text-2xl leading-none font-black tabular-nums"
                                >
                                    {{ match.home.score }}–{{
                                        match.away.score
                                    }}
                                </span>
                                <span
                                    v-else
                                    class="block font-display text-xl leading-none font-bold"
                                >
                                    {{
                                        formatKickoff(match.kickoff_at, 'time')
                                    }}
                                </span>
                            </span>
                            <span
                                class="flex min-w-0 items-center gap-2 font-semibold"
                            >
                                <TeamCrest
                                    :team="crestOf(match.away)"
                                    class="h-7 w-6 shrink-0"
                                />
                                <span class="truncate">{{
                                    match.away.name
                                }}</span>
                            </span>
                            <span
                                class="col-span-3 flex flex-wrap items-center justify-center gap-2 text-xs text-muted-foreground"
                            >
                                <Badge
                                    v-if="match.state === 'in'"
                                    class="bg-card-red text-white"
                                    >{{ match.status_label }}</Badge
                                >
                                <Badge v-else variant="outline">{{
                                    match.status_label
                                }}</Badge>
                                <span v-if="match.venue">{{
                                    match.venue
                                }}</span>
                            </span>
                        </div>

                        <div
                            class="flex flex-col items-center gap-1 sm:items-end"
                        >
                            <Button
                                v-if="gameIdOf(match) && can.narrate"
                                as-child
                                variant="outline"
                                size="sm"
                            >
                                <Link :href="live(gameIdOf(match)!)">
                                    <Radio class="size-4" />
                                    Já importado: narrar
                                </Link>
                            </Button>
                            <Badge
                                v-else-if="gameIdOf(match)"
                                variant="secondary"
                                >Já importado</Badge
                            >
                            <Button
                                v-else
                                size="sm"
                                :variant="queued(match) ? 'outline' : 'default'"
                                :disabled="busy(match)"
                                :data-test="`import-${match.external_id}`"
                                @click="importMatch(match)"
                            >
                                <Spinner
                                    v-if="importing === match.external_id"
                                />
                                <Clock
                                    v-else-if="queued(match)"
                                    class="size-4"
                                />
                                <CloudDownload v-else class="size-4" />
                                {{
                                    importing === match.external_id
                                        ? 'Importando…'
                                        : queued(match)
                                          ? 'Na fila'
                                          : 'Importar'
                                }}
                            </Button>
                            <p
                                v-if="importErrors[match.external_id]"
                                class="max-w-xs text-center text-xs text-destructive sm:text-right"
                                role="alert"
                            >
                                {{ importErrors[match.external_id] }}
                            </p>
                        </div>
                    </li>
                </ul>
            </section>
        </template>
    </div>
</template>
