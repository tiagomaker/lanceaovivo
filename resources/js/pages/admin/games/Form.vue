<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import GameController from '@/actions/App/Http/Controllers/Admin/GameController';
import NativeSelect from '@/components/admin/NativeSelect.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import TeamCrest from '@/components/match/TeamCrest.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index } from '@/routes/admin/games';
import { create as createTeam } from '@/routes/admin/teams';
import type { Team } from '@/types';

type EditableGame = {
    id: number;
    home_team_id: number;
    away_team_id: number;
    competition: string;
    round: string | null;
    venue: string | null;
    referee: string | null;
    home_formation: string;
    away_formation: string;
    kickoff_local: string;
};

const props = defineProps<{
    game: EditableGame | null;
    teams: Team[];
    formations: string[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Jogos', href: index() },
            { title: 'Partida', href: '#' },
        ],
    },
});

const canManageTeams = computed(() => usePage().props.auth.can.manage_teams);

const homeId = ref<string | number>(props.game?.home_team_id ?? '');
const awayId = ref<string | number>(props.game?.away_team_id ?? '');

const homeFormation = ref(props.game?.home_formation ?? '4-3-3');
const awayFormation = ref(props.game?.away_formation ?? '4-3-3');

const homeTeam = computed(() =>
    props.teams.find((t) => t.id === Number(homeId.value)),
);
const awayTeam = computed(() =>
    props.teams.find((t) => t.id === Number(awayId.value)),
);

const action = computed(() =>
    props.game
        ? GameController.update.form(props.game.id)
        : GameController.store.form(),
);

function defaultKickoff(): string {
    const d = new Date();
    d.setDate(d.getDate() + ((6 - d.getDay() + 7) % 7 || 7));
    d.setHours(16, 0, 0, 0);
    const pad = (n: number) => String(n).padStart(2, '0');

    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T16:00`;
}
</script>

<template>
    <Head :title="game ? 'Editar partida' : 'Nova partida'" />

    <div class="mx-auto w-full max-w-3xl space-y-8 p-4 md:p-6">
        <Heading
            :title="game ? 'Editar partida' : 'Nova partida'"
            description="Os dados aparecem no placar e no cabeçalho da página pública."
        />

        <div
            v-if="teams.length < 2"
            class="rounded-lg border border-dashed p-6 text-sm text-muted-foreground"
        >
            Cadastre pelo menos dois times para montar uma partida.
            <Link
                v-if="canManageTeams"
                :href="createTeam()"
                class="font-medium text-foreground underline underline-offset-4"
                >Cadastrar time</Link
            >
        </div>

        <Form
            v-else
            v-bind="action"
            class="space-y-8"
            v-slot="{ errors, processing }"
        >
            <fieldset
                class="grid gap-4 rounded-xl border bg-card p-4 sm:grid-cols-[1fr_auto_1fr] sm:items-start sm:p-6"
            >
                <legend class="px-1 text-sm font-semibold">Confronto</legend>

                <div class="grid gap-2">
                    <Label for="home_team_id">Mandante</Label>
                    <div class="flex items-center gap-2">
                        <TeamCrest
                            v-if="homeTeam"
                            :team="homeTeam"
                            class="h-8 w-7 shrink-0"
                        />
                        <NativeSelect
                            id="home_team_id"
                            v-model="homeId"
                            name="home_team_id"
                            required
                            :aria-invalid="!!errors.home_team_id"
                        >
                            <option value="" disabled>Escolha o time</option>
                            <option
                                v-for="team in teams"
                                :key="team.id"
                                :value="team.id"
                                :disabled="team.id === Number(awayId)"
                            >
                                {{ team.name }} ({{ team.players_count ?? 0 }}
                                jogadores)
                            </option>
                        </NativeSelect>
                    </div>
                    <InputError :message="errors.home_team_id" />
                    <Label for="home_formation" class="mt-2">Formação</Label>
                    <NativeSelect
                        id="home_formation"
                        name="home_formation"
                        v-model="homeFormation"
                    >
                        <option v-for="f in formations" :key="f" :value="f">
                            {{ f }}
                        </option>
                    </NativeSelect>
                    <InputError :message="errors.home_formation" />
                </div>

                <span
                    class="hidden self-center pt-6 font-display text-2xl font-black text-muted-foreground sm:block"
                    aria-hidden="true"
                    >x</span
                >

                <div class="grid gap-2">
                    <Label for="away_team_id">Visitante</Label>
                    <div class="flex items-center gap-2">
                        <TeamCrest
                            v-if="awayTeam"
                            :team="awayTeam"
                            class="h-8 w-7 shrink-0"
                        />
                        <NativeSelect
                            id="away_team_id"
                            v-model="awayId"
                            name="away_team_id"
                            required
                            :aria-invalid="!!errors.away_team_id"
                        >
                            <option value="" disabled>Escolha o time</option>
                            <option
                                v-for="team in teams"
                                :key="team.id"
                                :value="team.id"
                                :disabled="team.id === Number(homeId)"
                            >
                                {{ team.name }} ({{ team.players_count ?? 0 }}
                                jogadores)
                            </option>
                        </NativeSelect>
                    </div>
                    <InputError :message="errors.away_team_id" />
                    <Label for="away_formation" class="mt-2">Formação</Label>
                    <NativeSelect
                        id="away_formation"
                        name="away_formation"
                        v-model="awayFormation"
                    >
                        <option v-for="f in formations" :key="f" :value="f">
                            {{ f }}
                        </option>
                    </NativeSelect>
                    <InputError :message="errors.away_formation" />
                </div>
            </fieldset>

            <div class="grid gap-6 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label for="competition">Competição</Label>
                    <Input
                        id="competition"
                        name="competition"
                        required
                        :default-value="game?.competition ?? ''"
                        placeholder="Campeonato Gaúcho"
                    />
                    <InputError :message="errors.competition" />
                </div>
                <div class="grid gap-2">
                    <Label for="round">Rodada ou fase</Label>
                    <Input
                        id="round"
                        name="round"
                        :default-value="game?.round ?? ''"
                        placeholder="8ª rodada"
                    />
                    <InputError :message="errors.round" />
                </div>
                <div class="grid gap-2">
                    <Label for="kickoff_local">Data e horário (Brasília)</Label>
                    <Input
                        id="kickoff_local"
                        name="kickoff_local"
                        type="datetime-local"
                        required
                        :default-value="game?.kickoff_local ?? defaultKickoff()"
                    />
                    <InputError :message="errors.kickoff_local" />
                </div>
                <div class="grid gap-2">
                    <Label for="venue">Estádio</Label>
                    <Input
                        id="venue"
                        name="venue"
                        :default-value="game?.venue ?? ''"
                        placeholder="Estádio Centenário"
                    />
                    <InputError :message="errors.venue" />
                </div>
                <div class="grid gap-2 sm:col-span-2">
                    <Label for="referee">Árbitro</Label>
                    <Input
                        id="referee"
                        name="referee"
                        :default-value="game?.referee ?? ''"
                    />
                    <InputError :message="errors.referee" />
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <Button type="submit" :disabled="processing">
                    {{ game ? 'Salvar partida' : 'Criar e abrir narração' }}
                </Button>
                <Button as-child variant="ghost">
                    <Link :href="index()">Cancelar</Link>
                </Button>
            </div>
        </Form>
    </div>
</template>
