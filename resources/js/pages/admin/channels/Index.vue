<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ExternalLink, Pause, Play, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import ConfirmDelete from '@/components/admin/ConfirmDelete.vue';
import ListPagination from '@/components/admin/ListPagination.vue';
import ListSearch from '@/components/admin/ListSearch.vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    destroy,
    index,
    restore,
    show,
    suspend,
} from '@/routes/admin/channels';
import type { ChannelSummary, Pagination } from '@/types';

type ChannelRow = ChannelSummary & {
    owner: { name: string; email: string; verified: boolean } | null;
    games_count: number;
    teams_count: number;
    users_count: number;
    suspended: boolean;
    created_at: string | null;
};

defineProps<{
    channels: ChannelRow[];
    pagination: Pagination;
    search: string;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Canais', href: index() }] },
});

const busy = ref<number | null>(null);

function toggle(channel: ChannelRow) {
    const action = channel.suspended
        ? restore(channel.id)
        : suspend(channel.id);

    router.put(
        action.url,
        {},
        {
            preserveScroll: true,
            onStart: () => (busy.value = channel.id),
            onFinish: () => (busy.value = null),
        },
    );
}

const created = (iso: string | null) =>
    iso
        ? new Intl.DateTimeFormat('pt-BR', {
              day: 'numeric',
              month: 'short',
              year: 'numeric',
          }).format(new Date(iso))
        : '';
</script>

<template>
    <Head title="Canais" />

    <div class="mx-auto w-full max-w-5xl space-y-8 p-4 md:p-6">
        <Heading
            title="Canais"
            description="Transmissões que as pessoas criaram pelo cadastro público. Abra um canal para editar ou excluir as contas, os times e os jogos dele. Suspender tira a página do ar e impede a equipe de entrar; excluir apaga o canal com tudo o que há nele."
        />

        <ListSearch
            v-if="pagination.total > 0 || search"
            :search="search"
            placeholder="Buscar por nome, endereço ou dono"
            label="Buscar canais"
        />

        <p
            v-if="channels.length === 0 && search"
            class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground"
        >
            Nenhum canal encontrado para “{{ search }}”.
        </p>

        <p
            v-else-if="channels.length === 0"
            class="rounded-xl border bg-card p-6 text-sm text-muted-foreground"
        >
            Ninguém criou um canal ainda.
        </p>

        <ul v-else class="divide-y rounded-xl border bg-card">
            <li
                v-for="channel in channels"
                :key="channel.id"
                class="flex flex-wrap items-center gap-4 p-4"
                :data-test="`channel-${channel.id}`"
            >
                <div class="min-w-0 flex-1">
                    <p class="flex flex-wrap items-center gap-2 font-semibold">
                        <Link
                            :href="show(channel.id)"
                            class="truncate hover:underline"
                            >{{ channel.name }}</Link
                        >
                        <Badge v-if="channel.suspended" variant="destructive">
                            Suspenso
                        </Badge>
                        <Badge
                            v-else-if="channel.owner && !channel.owner.verified"
                            variant="outline"
                        >
                            E-mail não confirmado
                        </Badge>
                    </p>
                    <a
                        :href="channel.url"
                        target="_blank"
                        rel="noopener"
                        class="inline-flex max-w-full items-center gap-1 truncate text-sm text-muted-foreground hover:text-foreground hover:underline"
                    >
                        {{ channel.address }}
                        <ExternalLink class="size-3 shrink-0" />
                    </a>
                    <p class="mt-1 text-sm text-muted-foreground">
                        <template v-if="channel.owner"
                            >{{ channel.owner.name }} ·
                            {{ channel.owner.email }} ·
                        </template>
                        criado em {{ created(channel.created_at) }}
                    </p>
                    <p class="mt-2 flex flex-wrap gap-1.5">
                        <Badge variant="secondary" class="font-normal"
                            >{{ channel.games_count }}
                            {{
                                channel.games_count === 1 ? 'jogo' : 'jogos'
                            }}</Badge
                        >
                        <Badge variant="secondary" class="font-normal"
                            >{{ channel.teams_count }}
                            {{
                                channel.teams_count === 1 ? 'time' : 'times'
                            }}</Badge
                        >
                        <Badge variant="secondary" class="font-normal"
                            >{{ channel.users_count }}
                            {{
                                channel.users_count === 1 ? 'pessoa' : 'pessoas'
                            }}</Badge
                        >
                    </p>
                </div>

                <div class="flex items-center gap-1">
                    <Button
                        variant="ghost"
                        size="sm"
                        :disabled="busy === channel.id"
                        @click="toggle(channel)"
                    >
                        <component
                            :is="channel.suspended ? Play : Pause"
                            class="size-4"
                        />
                        {{ channel.suspended ? 'Reativar' : 'Suspender' }}
                    </Button>
                    <ConfirmDelete
                        :title="`Excluir ${channel.name}?`"
                        description="Apaga o canal, os times, os jogos, a narração e as contas da equipe. Não dá para desfazer."
                        confirm-label="Excluir canal"
                        :href="destroy(channel.id)"
                    >
                        <Button
                            variant="ghost"
                            size="icon"
                            class="size-8 text-muted-foreground hover:text-destructive"
                            :aria-label="`Excluir ${channel.name}`"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </ConfirmDelete>
                </div>
            </li>
        </ul>

        <ListPagination :pagination="pagination" :noun="['canal', 'canais']" />
    </div>
</template>
