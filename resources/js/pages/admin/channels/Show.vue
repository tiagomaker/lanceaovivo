<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Crown,
    ExternalLink,
    Pause,
    Pencil,
    Play,
    Radio,
    Trash2,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import ConfirmDelete from '@/components/admin/ConfirmDelete.vue';
import ListPagination from '@/components/admin/ListPagination.vue';
import ListSearch from '@/components/admin/ListSearch.vue';
import Heading from '@/components/Heading.vue';
import TeamCrest from '@/components/match/TeamCrest.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatKickoff } from '@/lib/match';
import {
    destroy as destroyChannel,
    index,
    restore,
    suspend,
} from '@/routes/admin/channels';
import {
    destroy as destroyGame,
    edit as editGame,
    live,
} from '@/routes/admin/games';
import { destroy as destroyTeam, edit as editTeam } from '@/routes/admin/teams';
import { destroy as destroyUser, edit as editUser } from '@/routes/admin/users';
import type {
    ChannelSummary,
    GameSummary,
    Pagination,
    Permission,
    PermissionOption,
    Team,
} from '@/types';

type Member = {
    id: number;
    name: string;
    email: string;
    is_master: boolean;
    verified: boolean;
    permissions: Permission[];
};

const props = defineProps<{
    channel: ChannelSummary & { suspended: boolean; created_at: string | null };
    users: Member[];
    teams: (Team & { players_count: number })[];
    games: (GameSummary & { public_url: string })[];
    gamesPagination: Pagination;
    search: string;
    permissions: PermissionOption[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Canais', href: index() },
            { title: 'Canal', href: '#' },
        ],
    },
});

const labels = computed(
    () =>
        Object.fromEntries(
            props.permissions.map((option) => [option.key, option.label]),
        ) as Record<Permission, string>,
);

const busy = ref(false);

function toggle() {
    const action = props.channel.suspended
        ? restore(props.channel.id)
        : suspend(props.channel.id);

    router.put(
        action.url,
        {},
        {
            preserveScroll: true,
            onStart: () => (busy.value = true),
            onFinish: () => (busy.value = false),
        },
    );
}
</script>

<template>
    <Head :title="channel.name" />

    <div class="mx-auto w-full max-w-5xl space-y-10 p-4 md:p-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <Heading
                    :title="channel.name"
                    description="Como master do site, você pode editar ou excluir qualquer conta, time ou jogo deste canal."
                />
                <p class="-mt-4 flex flex-wrap items-center gap-2 text-sm">
                    <a
                        :href="channel.url"
                        target="_blank"
                        rel="noopener"
                        class="inline-flex items-center gap-1 text-muted-foreground hover:text-foreground hover:underline"
                    >
                        {{ channel.address }}
                        <ExternalLink class="size-3" />
                    </a>
                    <Badge v-if="channel.suspended" variant="destructive"
                        >Suspenso</Badge
                    >
                </p>
            </div>
            <div class="flex items-center gap-2">
                <Button variant="outline" :disabled="busy" @click="toggle">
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
                    :href="destroyChannel(channel.id)"
                >
                    <Button variant="destructive">
                        <Trash2 class="size-4" />
                        Excluir canal
                    </Button>
                </ConfirmDelete>
            </div>
        </div>

        <section aria-labelledby="equipe" class="space-y-3">
            <h2 id="equipe" class="text-lg font-semibold">
                Equipe ({{ users.length }})
            </h2>
            <ul class="divide-y rounded-xl border bg-card">
                <li
                    v-for="user in users"
                    :key="user.id"
                    class="flex flex-wrap items-center gap-4 p-4"
                    :data-test="`member-${user.id}`"
                >
                    <div class="min-w-0 flex-1">
                        <p
                            class="flex flex-wrap items-center gap-2 font-semibold"
                        >
                            <span class="truncate">{{ user.name }}</span>
                            <Badge v-if="user.is_master" class="gap-1">
                                <Crown class="size-3" />
                                Dono do canal
                            </Badge>
                            <Badge v-if="!user.verified" variant="outline"
                                >E-mail não confirmado</Badge
                            >
                        </p>
                        <p class="truncate text-sm text-muted-foreground">
                            {{ user.email }}
                        </p>
                        <p
                            v-if="!user.is_master"
                            class="mt-2 flex flex-wrap gap-1.5"
                        >
                            <Badge
                                v-for="permission in user.permissions"
                                :key="permission"
                                variant="secondary"
                                class="font-normal"
                            >
                                {{ labels[permission] ?? permission }}
                            </Badge>
                        </p>
                    </div>
                    <div class="flex items-center gap-1">
                        <Button
                            as-child
                            variant="ghost"
                            size="icon"
                            class="size-8"
                        >
                            <Link
                                :href="editUser(user.id)"
                                :aria-label="`Editar ${user.name}`"
                            >
                                <Pencil class="size-4" />
                            </Link>
                        </Button>
                        <ConfirmDelete
                            v-if="!user.is_master"
                            :title="`Excluir a conta de ${user.name}?`"
                            description="A pessoa perde o acesso ao painel do canal na hora. Os jogos e lances continuam."
                            confirm-label="Excluir conta"
                            :href="destroyUser(user.id)"
                        >
                            <Button
                                variant="ghost"
                                size="icon"
                                class="size-8 text-muted-foreground hover:text-destructive"
                                :aria-label="`Excluir ${user.name}`"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </ConfirmDelete>
                    </div>
                </li>
            </ul>
            <p class="text-xs text-muted-foreground">
                A conta de quem criou o canal só sai junto com o canal.
            </p>
        </section>

        <section aria-labelledby="times" class="space-y-3">
            <h2 id="times" class="text-lg font-semibold">
                Times ({{ teams.length }})
            </h2>
            <p
                v-if="teams.length === 0"
                class="rounded-xl border bg-card p-4 text-sm text-muted-foreground"
            >
                Nenhum time cadastrado.
            </p>
            <ul v-else class="divide-y rounded-xl border bg-card">
                <li
                    v-for="team in teams"
                    :key="team.id"
                    class="flex items-center gap-3 p-3"
                    :data-test="`team-${team.id}`"
                >
                    <TeamCrest :team="team" class="h-7 w-6 shrink-0" />
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-medium">{{ team.name }}</p>
                        <p class="text-xs text-muted-foreground">
                            {{ team.players_count }}
                            {{
                                team.players_count === 1
                                    ? 'jogador'
                                    : 'jogadores'
                            }}
                        </p>
                    </div>
                    <Button as-child variant="ghost" size="icon" class="size-8">
                        <Link
                            :href="editTeam(team.id)"
                            :aria-label="`Editar ${team.name}`"
                        >
                            <Pencil class="size-4" />
                        </Link>
                    </Button>
                    <ConfirmDelete
                        :title="`Excluir ${team.name}?`"
                        description="Apaga o time e o elenco. Um time com jogos cadastrados só pode ser excluído depois dos jogos."
                        confirm-label="Excluir time"
                        :href="destroyTeam(team.id)"
                    >
                        <Button
                            variant="ghost"
                            size="icon"
                            class="size-8 text-muted-foreground hover:text-destructive"
                            :aria-label="`Excluir ${team.name}`"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </ConfirmDelete>
                </li>
            </ul>
        </section>

        <section aria-labelledby="jogos" class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="jogos" class="text-lg font-semibold">
                    Jogos ({{ gamesPagination.total }})
                </h2>
                <ListSearch
                    v-if="gamesPagination.total > 0 || search"
                    :search="search"
                    placeholder="Buscar por time ou campeonato"
                    label="Buscar jogos do canal"
                />
            </div>
            <p
                v-if="games.length === 0"
                class="rounded-xl border bg-card p-4 text-sm text-muted-foreground"
            >
                {{
                    search
                        ? `Nenhum jogo encontrado para “${search}”.`
                        : 'Nenhum jogo cadastrado.'
                }}
            </p>
            <ul v-else class="divide-y rounded-xl border bg-card">
                <li
                    v-for="game in games"
                    :key="game.id"
                    class="flex flex-wrap items-center gap-3 p-3"
                    :data-test="`game-${game.id}`"
                >
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-medium">
                            {{ game.home_team.name }}
                            {{
                                game.status === 'scheduled'
                                    ? 'x'
                                    : `${game.home_score} x ${game.away_score}`
                            }}
                            {{ game.away_team.name }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{ game.status_label }} ·
                            {{ formatKickoff(game.kickoff_at) }} ·
                            {{ game.competition }}
                        </p>
                    </div>
                    <Button as-child variant="ghost" size="icon" class="size-8">
                        <a
                            :href="game.public_url"
                            target="_blank"
                            rel="noopener"
                            :aria-label="`Abrir a página pública de ${game.home_team.name} x ${game.away_team.name}`"
                        >
                            <ExternalLink class="size-4" />
                        </a>
                    </Button>
                    <Button as-child variant="ghost" size="icon" class="size-8">
                        <Link
                            :href="live(game.id)"
                            :aria-label="`Narrar ${game.home_team.name} x ${game.away_team.name}`"
                        >
                            <Radio class="size-4" />
                        </Link>
                    </Button>
                    <Button as-child variant="ghost" size="icon" class="size-8">
                        <Link
                            :href="editGame(game.id)"
                            :aria-label="`Editar ${game.home_team.name} x ${game.away_team.name}`"
                        >
                            <Pencil class="size-4" />
                        </Link>
                    </Button>
                    <ConfirmDelete
                        :title="`Excluir ${game.home_team.name} x ${game.away_team.name}?`"
                        description="Apaga o jogo com a narração, as escalações e os votos da torcida."
                        confirm-label="Excluir jogo"
                        :href="destroyGame(game.id)"
                    >
                        <Button
                            variant="ghost"
                            size="icon"
                            class="size-8 text-muted-foreground hover:text-destructive"
                            :aria-label="`Excluir ${game.home_team.name} x ${game.away_team.name}`"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </ConfirmDelete>
                </li>
            </ul>
            <ListPagination
                :pagination="gamesPagination"
                :noun="['jogo', 'jogos']"
                preserve-scroll
            />
        </section>
    </div>
</template>
