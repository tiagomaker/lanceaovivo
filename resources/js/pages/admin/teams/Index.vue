<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import ListPagination from '@/components/admin/ListPagination.vue';
import ListSearch from '@/components/admin/ListSearch.vue';
import Heading from '@/components/Heading.vue';
import TeamCrest from '@/components/match/TeamCrest.vue';
import { Button } from '@/components/ui/button';
import { create, edit, index } from '@/routes/admin/teams';
import type { Pagination, Team } from '@/types';

defineOptions({ layout: { breadcrumbs: [{ title: 'Times', href: index() }] } });

defineProps<{ teams: Team[]; pagination: Pagination; search: string }>();
</script>

<template>
    <Head title="Times" />

    <div class="mx-auto w-full max-w-5xl space-y-8 p-4 md:p-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                title="Times"
                description="Cores, sigla e elenco de cada clube. É daqui que saem as escalações."
            />
            <Button as-child>
                <Link :href="create()">
                    <Plus class="size-4" />
                    Novo time
                </Link>
            </Button>
        </div>

        <ListSearch
            v-if="pagination.total > 0 || search"
            :search="search"
            placeholder="Buscar por nome, sigla ou cidade"
            label="Buscar times"
        />

        <p
            v-if="teams.length === 0 && search"
            class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground"
        >
            Nenhum time encontrado para “{{ search }}”.
        </p>

        <div
            v-else-if="teams.length === 0"
            class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground"
        >
            Nenhum time cadastrado.
            <Link
                :href="create()"
                class="font-medium text-foreground underline underline-offset-4"
                >Cadastre o primeiro</Link
            >
            para montar uma partida.
        </div>

        <ul v-else class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <li v-for="team in teams" :key="team.id">
                <Link
                    :href="edit(team.id)"
                    class="group relative flex items-center gap-4 overflow-hidden rounded-xl border bg-card p-4 transition-colors hover:border-foreground/30 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                >
                    <span
                        class="absolute inset-y-0 left-0 w-1"
                        :style="{
                            background: `linear-gradient(${team.primary_color} 50%, ${team.secondary_color} 50%)`,
                        }"
                        aria-hidden="true"
                    />
                    <TeamCrest :team="team" class="h-14 w-12" />
                    <span class="min-w-0 flex-1">
                        <span
                            class="block truncate font-semibold group-hover:underline group-hover:underline-offset-4"
                            >{{ team.name }}</span
                        >
                        <span
                            class="block truncate text-sm text-muted-foreground"
                        >
                            {{ team.city ?? 'Cidade não informada' }}
                        </span>
                        <span
                            class="mt-1 block text-xs"
                            :class="
                                (team.players_count ?? 0) < 11
                                    ? 'text-destructive'
                                    : 'text-muted-foreground'
                            "
                        >
                            <template v-if="(team.players_count ?? 0) === 0"
                                >Sem elenco cadastrado</template
                            >
                            <template v-else-if="(team.players_count ?? 0) < 11"
                                >{{ team.players_count }} jogadores, faltam
                                {{ 11 - (team.players_count ?? 0) }} para
                                escalar</template
                            >
                            <template v-else
                                >{{ team.players_count }} jogadores</template
                            >
                        </span>
                    </span>
                    <span
                        class="font-display text-2xl font-black text-muted-foreground/40"
                        aria-hidden="true"
                        >{{ team.short_name }}</span
                    >
                </Link>
            </li>
        </ul>

        <ListPagination :pagination="pagination" :noun="['time', 'times']" />
    </div>
</template>
