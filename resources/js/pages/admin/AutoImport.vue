<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { CalendarSync, CircleAlert, Radio, Search } from '@lucide/vue';
import { computed, ref } from 'vue';
import AutoImportController from '@/actions/App/Http/Controllers/Admin/AutoImportController';
import NativeSelect from '@/components/admin/NativeSelect.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatKickoff } from '@/lib/match';
import { live } from '@/routes/admin/games';

type Group = {
    title: string;
    competitions: { value: string; label: string }[];
};

type Recent = {
    id: number;
    match: string;
    competition: string;
    kickoff_at: string | null;
    status: 'imported' | 'deleted' | 'failed';
    game_id: number | null;
    error: string | null;
    attempts: number;
    updated_at: string | null;
};

type LastRun = {
    at: string;
    found: number;
    imported: number;
    failed: number;
    pending: number;
    errors: Record<string, string>;
};

const props = defineProps<{
    settings: { enabled: boolean; leagues: string[]; days: number };
    groups: Group[];
    days: { value: number; label: string }[];
    every_minutes: number;
    last_run: LastRun | null;
    recent: Recent[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Importação automática',
                href: AutoImportController.index(),
            },
        ],
    },
});

const form = useForm({
    enabled: props.settings.enabled,
    leagues: [...props.settings.leagues],
    days: props.settings.days,
});

const labels = computed(
    () =>
        new Map(
            props.groups.flatMap((g) =>
                g.competitions.map((c) => [c.value, c.label] as const),
            ),
        ),
);

function groupState(group: Group): 'all' | 'some' | 'none' {
    const picked = group.competitions.filter((c) =>
        form.leagues.includes(c.value),
    ).length;

    return picked === 0
        ? 'none'
        : picked === group.competitions.length
          ? 'all'
          : 'some';
}

function toggleGroup(group: Group) {
    const keys = group.competitions.map((c) => c.value);
    form.leagues =
        groupState(group) === 'all'
            ? form.leagues.filter((k) => !keys.includes(k))
            : [...new Set([...form.leagues, ...keys])];
}

function save() {
    form.put(AutoImportController.update().url, { preserveScroll: true });
}

const running = ref(false);
const runError = ref<string | null>(null);

function runNow() {
    // Never an empty body: the host's firewall refuses empty POSTs.
    router.post(
        AutoImportController.run().url,
        { search: true },
        {
            preserveScroll: true,
            onStart: () => {
                running.value = true;
                runError.value = null;
            },
            onError: (errors) => (runError.value = errors.run ?? null),
            onFinish: () => (running.value = false),
        },
    );
}

const statusLabel: Record<Recent['status'], string> = {
    imported: 'Importado',
    deleted: 'Excluído depois',
    failed: 'Erro',
};

function when(iso: string | null): string {
    return iso ? formatKickoff(iso) : '—';
}
</script>

<template>
    <Head title="Importação automática" />

    <div class="mx-auto w-full max-w-4xl space-y-8 p-4 md:p-6">
        <Heading
            title="Importação automática"
            description="O site busca sozinho os jogos dos campeonatos marcados, importa cada partida e já liga a narração automática. Você continua podendo narrar, editar ou excluir qualquer jogo."
        />

        <form class="space-y-6" @submit.prevent="save">
            <label
                class="flex cursor-pointer items-start gap-4 rounded-xl border bg-card p-4 transition-colors has-checked:border-primary/60 has-checked:bg-primary/5 sm:p-6"
            >
                <input
                    v-model="form.enabled"
                    type="checkbox"
                    class="mt-1 size-5 shrink-0 accent-primary"
                    data-test="auto-import-enabled"
                />
                <span class="space-y-1">
                    <span class="block font-semibold">
                        Importar e narrar jogos automaticamente
                    </span>
                    <span class="block text-sm text-muted-foreground">
                        A cada {{ every_minutes }} minutos o site procura jogos
                        novos. Cada partida é importada uma vez só: se você
                        excluir um jogo, ele não volta.
                    </span>
                </span>
            </label>

            <div class="grid gap-2 sm:max-w-xs">
                <Label for="days">Quais jogos buscar</Label>
                <NativeSelect id="days" v-model.number="form.days">
                    <option v-for="d in days" :key="d.value" :value="d.value">
                        {{ d.label }}
                    </option>
                </NativeSelect>
                <InputError :message="form.errors.days" />
            </div>

            <div class="grid gap-4 md:grid-cols-2">
                <fieldset
                    v-for="group in groups"
                    :key="group.title"
                    class="grid content-start gap-2 rounded-xl border bg-card p-4"
                >
                    <legend class="sr-only">{{ group.title }}</legend>
                    <div class="mb-1 flex items-center justify-between gap-2">
                        <span class="text-sm font-semibold" aria-hidden="true">
                            {{ group.title }}
                        </span>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="h-7 px-2 text-xs"
                            @click="toggleGroup(group)"
                        >
                            {{
                                groupState(group) === 'all'
                                    ? 'Desmarcar todos'
                                    : 'Marcar todos'
                            }}
                        </Button>
                    </div>

                    <label
                        v-for="c in group.competitions"
                        :key="c.value"
                        class="flex cursor-pointer items-center gap-3 rounded-lg px-2 py-1.5 text-sm hover:bg-muted"
                    >
                        <input
                            v-model="form.leagues"
                            type="checkbox"
                            :value="c.value"
                            class="size-4 shrink-0 accent-primary"
                            :data-test="`league-${c.value}`"
                        />
                        {{ c.label }}
                    </label>
                </fieldset>
            </div>
            <InputError :message="form.errors.leagues" />

            <div class="flex flex-wrap items-center gap-3">
                <Button type="submit" :disabled="form.processing">
                    <Spinner v-if="form.processing" />
                    Salvar
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    :disabled="running || !settings.enabled || form.isDirty"
                    :title="
                        form.isDirty
                            ? 'Salve as mudanças antes de buscar'
                            : undefined
                    "
                    data-test="auto-import-run"
                    @click="runNow"
                >
                    <Spinner v-if="running" />
                    <Search v-else />
                    {{ running ? 'Buscando…' : 'Buscar agora' }}
                </Button>
                <span v-if="form.isDirty" class="text-sm text-muted-foreground">
                    Mudanças ainda não salvas.
                </span>
            </div>
            <InputError :message="runError ?? undefined" />
        </form>

        <section class="space-y-3" aria-labelledby="last-run">
            <h2 id="last-run" class="text-base font-semibold">Última busca</h2>
            <div class="rounded-xl border bg-card p-4 text-sm">
                <p v-if="!last_run" class="text-muted-foreground">
                    Ainda não houve nenhuma busca.
                </p>
                <template v-else>
                    <p class="flex flex-wrap items-center gap-x-2 gap-y-1">
                        <CalendarSync
                            class="size-4 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <span>{{ when(last_run.at) }}:</span>
                        <span>
                            {{ last_run.found }} encontrados,
                            {{ last_run.imported }} importados<template
                                v-if="last_run.failed"
                                >, {{ last_run.failed }} com erro</template
                            ><template v-if="last_run.pending"
                                >, {{ last_run.pending }} na fila para a próxima
                                busca</template
                            >.
                        </span>
                    </p>
                    <ul
                        v-if="Object.keys(last_run.errors).length"
                        class="mt-3 space-y-1"
                    >
                        <li
                            v-for="(message, league) in last_run.errors"
                            :key="league"
                            class="flex items-start gap-2 text-destructive"
                        >
                            <CircleAlert
                                class="mt-0.5 size-4 shrink-0"
                                aria-hidden="true"
                            />
                            {{ labels.get(String(league)) ?? league }}:
                            {{ message }}
                        </li>
                    </ul>
                </template>
            </div>
        </section>

        <section class="space-y-3" aria-labelledby="recent">
            <h2 id="recent" class="text-base font-semibold">
                Jogos importados automaticamente
            </h2>
            <p
                v-if="!recent.length"
                class="rounded-xl border bg-card p-4 text-sm text-muted-foreground"
            >
                Nenhum jogo importado automaticamente ainda.
            </p>
            <ul v-else class="divide-y rounded-xl border bg-card">
                <li
                    v-for="r in recent"
                    :key="r.id"
                    class="flex flex-wrap items-center gap-x-4 gap-y-2 p-3 sm:px-4"
                >
                    <div class="min-w-0 flex-1 basis-60">
                        <p class="font-medium">{{ r.match }}</p>
                        <p class="text-sm text-muted-foreground">
                            {{ r.competition }} · {{ when(r.kickoff_at) }}
                        </p>
                        <p v-if="r.error" class="mt-1 text-sm text-destructive">
                            {{ r.error }}
                            <template v-if="r.status === 'failed'">
                                (tentativa {{ r.attempts }})
                            </template>
                        </p>
                    </div>
                    <Badge
                        :variant="
                            r.status === 'failed'
                                ? 'destructive'
                                : r.status === 'deleted'
                                  ? 'outline'
                                  : 'secondary'
                        "
                    >
                        {{ statusLabel[r.status] }}
                    </Badge>
                    <Button
                        v-if="r.game_id"
                        as-child
                        size="sm"
                        variant="outline"
                    >
                        <Link :href="live(r.game_id)">
                            <Radio />
                            Narrar
                        </Link>
                    </Button>
                </li>
            </ul>
        </section>
    </div>
</template>
