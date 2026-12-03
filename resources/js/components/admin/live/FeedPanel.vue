<script setup lang="ts">
import { Link, router, useForm, usePage, usePoll } from '@inertiajs/vue3';
import { useIntervalFn, useNow } from '@vueuse/core';
import { ExternalLink, RefreshCw, Satellite, Unplug } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import ConfirmDelete from '@/components/admin/ConfirmDelete.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { importMethod } from '@/routes/admin/games';
import {
    destroy as feedDestroy,
    store as feedStore,
    sync as feedSync,
    update as feedUpdate,
} from '@/routes/admin/games/feed';
import type { FeedOption, GameFeed, Option } from '@/types';

const props = defineProps<{
    gameId: number;
    feed: GameFeed | null;
    options: Option<FeedOption>[];
    intervals: number[];
}>();

const can = computed(() => usePage().props.auth.can);

// Keep "last update" fresh while the feed works in the background.
const { start, stop } = usePoll(
    20_000,
    { only: ['feed'] },
    { autoStart: false },
);
watch(
    () => props.feed?.enabled,
    (enabled) => (enabled ? start() : stop()),
    { immediate: true },
);

const now = useNow({ scheduler: (tick) => useIntervalFn(tick, 5_000) });

function ago(iso: string | null): string {
    if (!iso) {
        return 'nunca';
    }

    const seconds = Math.max(
        0,
        Math.round((now.value.getTime() - new Date(iso).getTime()) / 1000),
    );

    if (seconds < 60) return `há ${seconds} s`;
    if (seconds < 3600) return `há ${Math.floor(seconds / 60)} min`;

    return `há ${Math.floor(seconds / 3600)} h`;
}

const state = computed(() => {
    if (!props.feed) return null;
    if (props.feed.last_error) return 'error';

    return props.feed.enabled ? 'on' : 'off';
});

const saving = ref(false);

type FeedChanges = {
    enabled?: boolean;
    interval_seconds?: number;
    options?: Partial<Record<FeedOption, boolean>>;
};

function update(data: FeedChanges) {
    router.put(feedUpdate(props.gameId).url, data, {
        preserveScroll: true,
        preserveState: true,
        only: ['feed'],
        onStart: () => (saving.value = true),
        onFinish: () => (saving.value = false),
    });
}

function toggleOption(option: FeedOption, value: boolean | 'indeterminate') {
    update({ options: { [option]: value === true } });
}

const syncing = ref(false);

function syncNow() {
    router.post(
        feedSync(props.gameId).url,
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => (syncing.value = true),
            onFinish: () => (syncing.value = false),
        },
    );
}

const linkForm = useForm({ url: '' });

function connect() {
    linkForm.post(feedStore(props.gameId).url, {
        preserveScroll: true,
        onSuccess: () => linkForm.reset(),
    });
}

const intervalLabel = (seconds: number) =>
    seconds < 60 ? `${seconds} s` : `${seconds / 60} min`;
</script>

<template>
    <section class="rounded-xl border bg-card" aria-labelledby="feed-title">
        <header class="flex items-center justify-between gap-3 border-b p-4">
            <h2 id="feed-title" class="flex items-center gap-2 font-semibold">
                <Satellite class="size-4" />
                Narração automática
            </h2>
            <span
                v-if="state"
                class="inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-xs font-medium"
                :class="{
                    'bg-turf/15 text-turf': state === 'on',
                    'bg-muted text-muted-foreground': state === 'off',
                    'bg-destructive/10 text-destructive': state === 'error',
                }"
            >
                <span
                    class="size-1.5 rounded-full"
                    :class="{
                        'live-dot bg-turf': state === 'on',
                        'bg-muted-foreground': state === 'off',
                        'bg-destructive': state === 'error',
                    }"
                    aria-hidden="true"
                />
                {{
                    state === 'on'
                        ? 'Ligada'
                        : state === 'off'
                          ? 'Pausada'
                          : 'Com erro'
                }}
            </span>
        </header>

        <!-- Not connected yet. -->
        <form v-if="!feed" class="space-y-3 p-4" @submit.prevent="connect">
            <p class="text-sm text-muted-foreground">
                Cole o link deste jogo na ESPN, no ge, no UOL ou no Terra.
                Placar, lances, narração, escalações e estatísticas passam a
                entrar sozinhos, e você continua narrando junto.
            </p>
            <div class="grid gap-1.5">
                <Input
                    v-model="linkForm.url"
                    type="url"
                    inputmode="url"
                    placeholder="https://..."
                    aria-label="Link do jogo na fonte"
                    required
                    :aria-invalid="!!linkForm.errors.url"
                />
                <InputError :message="linkForm.errors.url" />
            </div>
            <Button
                type="submit"
                class="w-full"
                :disabled="linkForm.processing"
            >
                {{ linkForm.processing ? 'Conectando…' : 'Conectar fonte' }}
            </Button>
            <p v-if="can.manage_games" class="text-xs text-muted-foreground">
                Ainda não criou o jogo?
                <Link
                    :href="importMethod()"
                    class="font-medium text-foreground underline underline-offset-4"
                    >Busque e importe pela lista de campeonatos</Link
                >.
            </p>
        </form>

        <template v-if="feed">
            <div class="space-y-3 p-4 text-sm">
                <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5">
                    <dt class="text-muted-foreground">Fonte</dt>
                    <dd class="min-w-0">
                        <a
                            v-if="feed.source_url"
                            :href="feed.source_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-1 font-medium hover:underline"
                        >
                            {{ feed.provider_label }}
                            <ExternalLink class="size-3.5" />
                        </a>
                        <span v-else class="font-medium">{{
                            feed.provider_label
                        }}</span>
                    </dd>
                    <dt class="text-muted-foreground">Última leitura</dt>
                    <dd>{{ ago(feed.last_synced_at) }}</dd>
                </dl>

                <p
                    v-if="feed.last_error"
                    class="rounded-md bg-destructive/10 px-3 py-2 text-xs text-destructive"
                    role="alert"
                >
                    {{ feed.last_error }}
                </p>

                <label class="flex cursor-pointer items-start gap-2.5">
                    <Checkbox
                        :model-value="feed.enabled"
                        :disabled="saving"
                        class="mt-0.5"
                        @update:model-value="
                            (v) => update({ enabled: v === true })
                        "
                    />
                    <span>
                        <span class="font-medium">Atualizar sozinho</span>
                        <span class="block text-xs text-muted-foreground"
                            >Desligue para assumir o jogo à mão. Nada do que já
                            entrou é apagado.</span
                        >
                    </span>
                </label>

                <div
                    class="flex items-center gap-2"
                    role="group"
                    aria-label="Intervalo de atualização"
                >
                    <span class="text-xs text-muted-foreground">A cada</span>
                    <Button
                        v-for="seconds in intervals"
                        :key="seconds"
                        type="button"
                        size="sm"
                        :variant="
                            feed.interval_seconds === seconds
                                ? 'default'
                                : 'outline'
                        "
                        class="h-7 px-2.5 text-xs"
                        :aria-pressed="feed.interval_seconds === seconds"
                        :disabled="saving"
                        @click="update({ interval_seconds: seconds })"
                    >
                        {{ intervalLabel(seconds) }}
                    </Button>
                </div>
            </div>

            <fieldset class="space-y-2 border-t p-4">
                <legend class="sr-only">O que importar</legend>
                <p class="text-xs font-medium text-muted-foreground">
                    O que entra sozinho
                </p>
                <label
                    v-for="option in options"
                    :key="option.value"
                    class="flex cursor-pointer items-center gap-2.5 text-sm"
                >
                    <Checkbox
                        :model-value="feed.options[option.value]"
                        :disabled="saving"
                        @update:model-value="
                            (v) => toggleOption(option.value, v)
                        "
                    />
                    {{ option.label }}
                </label>
            </fieldset>

            <p class="border-t px-4 py-3 text-xs text-muted-foreground">
                Seus lances entram na mesma linha do tempo. Editar um lance
                importado o deixa como você escreveu; apagar impede que ele
                volte<template v-if="feed.dismissed_count">
                    ({{ feed.dismissed_count }} apagados até agora)</template
                >.
            </p>

            <div class="flex items-center gap-2 border-t p-3">
                <Button
                    size="sm"
                    variant="outline"
                    class="flex-1"
                    :disabled="syncing"
                    @click="syncNow"
                >
                    <RefreshCw
                        class="size-4"
                        :class="syncing && 'animate-spin'"
                    />
                    {{ syncing ? 'Atualizando…' : 'Atualizar agora' }}
                </Button>
                <ConfirmDelete
                    title="Desconectar a fonte?"
                    description="A narração automática para. Os lances que já entraram continuam na partida."
                    confirm-label="Desconectar"
                    :href="feedDestroy(gameId)"
                >
                    <Button
                        size="sm"
                        variant="ghost"
                        class="text-muted-foreground hover:text-destructive"
                    >
                        <Unplug class="size-4" />
                        Desconectar
                    </Button>
                </ConfirmDelete>
            </div>
        </template>
    </section>
</template>
