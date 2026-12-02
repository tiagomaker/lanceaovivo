<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { CloudDownload, Link2, Radio, Search } from '@lucide/vue';
import { computed, ref } from 'vue';
import AlertError from '@/components/AlertError.vue';
import NativeSelect from '@/components/admin/NativeSelect.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import TeamCrest from '@/components/match/TeamCrest.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatKickoff, TIMEZONE } from '@/lib/match';
import { importMethod, index, live } from '@/routes/admin/games';
import { store as importStore } from '@/routes/admin/games/import';
import type { MatchListing, Option } from '@/types';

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

// One import at a time; the button of the match being imported shows it.
const importing = ref<string | null>(null);

function importMatch(match: MatchListing) {
    router.post(
        importStore().url,
        { external_id: match.external_id, league: match.league },
        {
            onStart: () => (importing.value = match.external_id),
            onFinish: () => (importing.value = null),
        },
    );
}

// A failed import from the list comes back as a validation error on the page.
// Failed imports come back as validation errors on the page.
const page = usePage();
const errors = computed(() => page.props.errors as Record<string, string>);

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
            v-if="errors.external_id"
            :errors="[errors.external_id]"
            title="Não foi possível importar esse jogo."
        />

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

                        <div class="flex justify-center sm:justify-end">
                            <Button
                                v-if="match.game_id"
                                as-child
                                variant="outline"
                                size="sm"
                            >
                                <Link :href="live(match.game_id)">
                                    <Radio class="size-4" />
                                    Já importado: narrar
                                </Link>
                            </Button>
                            <Button
                                v-else
                                size="sm"
                                :disabled="importing !== null"
                                @click="importMatch(match)"
                            >
                                <CloudDownload class="size-4" />
                                {{
                                    importing === match.external_id
                                        ? 'Importando…'
                                        : 'Importar'
                                }}
                            </Button>
                        </div>
                    </li>
                </ul>
            </section>
        </template>
    </div>
</template>
