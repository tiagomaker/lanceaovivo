<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    BellRing,
    ClipboardList,
    DownloadCloud,
    MessageSquareText,
    Share2,
    UsersRound,
} from '@lucide/vue';
import { computed } from 'vue';
import LiveStrip from '@/components/match/LiveStrip.vue';
import PublicShell from '@/components/match/PublicShell.vue';
import { useLiveFallback } from '@/composables/useLiveFallback';
import { dashboard, login } from '@/routes';
import type { GameSummary } from '@/types';

const props = defineProps<{
    domain: string;
    live: (GameSummary & { channel_name: string | null })[];
    limits: { teams: number; games: number; members: number; feeds: number };
}>();

const page = usePage();
const signedIn = computed(() => Boolean(page.props.auth?.user));

useLiveFallback(['live']);

const features = [
    {
        icon: MessageSquareText,
        title: 'Narração lance a lance',
        text: 'Gols, cartões, substituições e comentários aparecem na hora para quem está acompanhando, com o placar e o relógio do jogo.',
    },
    {
        icon: ClipboardList,
        title: 'Times e escalações',
        text: 'Cadastre os elencos com escudo e cores, monte a escalação no campinho e mude a formação durante o jogo.',
    },
    {
        icon: BellRing,
        title: 'A torcida participa',
        text: 'Palpite do resultado, craque do jogo, reações a cada lance e aviso de gol no celular de quem pedir.',
    },
    {
        icon: Share2,
        title: 'Link pronto para compartilhar',
        text: 'Cada jogo tem um endereço próprio e, no WhatsApp, a prévia mostra o placar atualizado com os escudos.',
    },
    {
        icon: DownloadCloud,
        title: 'Jogos profissionais também',
        text: 'Importe partidas do Brasileirão, da Libertadores e de outras ligas e deixe a narração automática trabalhar.',
    },
    {
        icon: UsersRound,
        title: 'Narre em equipe',
        text: 'Convide outras pessoas e escolha quem narra, quem cuida dos times e quem marca os jogos.',
    },
];
</script>

<template>
    <Head title="Crie sua transmissão" />

    <PublicShell>
        <section class="pitch-stripes border-b border-white/[0.08] bg-pitch">
            <div class="mx-auto max-w-6xl px-4 py-12 sm:px-6 sm:py-16">
                <p
                    class="mb-4 inline-flex items-center gap-2 rounded-full bg-flood/15 px-3 py-1 text-sm font-semibold text-flood"
                >
                    Canais do Lance ao Vivo
                </p>
                <h1
                    class="max-w-3xl font-display text-[clamp(2.6rem,7vw,4.75rem)] leading-[0.95] font-black text-balance"
                >
                    Narre os seus jogos ao vivo.
                </h1>
                <p class="mt-4 max-w-xl text-lg text-pretty text-chalk/75">
                    Crie um canal de graça para o seu time, campeonato ou
                    pelada. A torcida acompanha placar, escalações e cada lance
                    pelo link, sem instalar nada.
                </p>

                <div class="mt-8 flex flex-wrap items-center gap-3">
                    <Link
                        v-if="signedIn"
                        :href="dashboard()"
                        class="inline-flex h-12 items-center rounded-lg bg-flood px-6 font-semibold text-pitch-deep transition-colors hover:bg-flood/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-flood"
                    >
                        Abrir meu painel
                    </Link>
                    <template v-else>
                        <Link
                            href="/cadastro"
                            class="inline-flex h-12 items-center rounded-lg bg-flood px-6 font-semibold text-pitch-deep transition-colors hover:bg-flood/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-flood"
                        >
                            Criar meu canal
                        </Link>
                        <Link
                            :href="login()"
                            class="inline-flex h-12 items-center rounded-lg border border-white/20 px-6 font-semibold text-chalk transition-colors hover:bg-white/5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-flood"
                        >
                            Já tenho conta
                        </Link>
                    </template>
                </div>

                <p class="mt-6 text-sm text-chalk/60">
                    Seu canal fica em
                    <span class="font-medium text-chalk/85"
                        >{{ domain }}/<span class="text-flood"
                            >seu-time</span
                        ></span
                    >
                </p>
            </div>
        </section>

        <section
            v-if="props.live.length"
            aria-labelledby="ao-vivo"
            class="border-b border-white/[0.08]"
        >
            <div class="mx-auto max-w-6xl px-4 py-10 sm:px-6">
                <h2
                    id="ao-vivo"
                    class="mb-4 flex items-center gap-2.5 font-display text-2xl font-bold"
                >
                    <span class="live-dot size-2.5 rounded-full bg-card-red" />
                    Ao vivo nos canais
                </h2>
                <ul class="grid grid-cols-1 gap-3 lg:grid-cols-2">
                    <li v-for="game in props.live" :key="game.id">
                        <p
                            v-if="game.channel_name"
                            class="mb-1.5 text-sm font-medium text-chalk/65"
                        >
                            {{ game.channel_name }}
                        </p>
                        <LiveStrip :game="game" />
                    </li>
                </ul>
            </div>
        </section>

        <section
            aria-labelledby="recursos"
            class="mx-auto max-w-6xl px-4 py-12 sm:px-6"
        >
            <h2 id="recursos" class="font-display text-3xl font-bold">
                Tudo o que o Lance ao Vivo faz, no seu canal
            </h2>
            <ul
                class="mt-8 grid gap-x-10 gap-y-8 sm:grid-cols-2 lg:grid-cols-3"
            >
                <li v-for="feature in features" :key="feature.title">
                    <component
                        :is="feature.icon"
                        class="size-6 text-flood"
                        aria-hidden="true"
                    />
                    <h3 class="mt-3 font-semibold">{{ feature.title }}</h3>
                    <p class="mt-1.5 text-sm leading-relaxed text-chalk/70">
                        {{ feature.text }}
                    </p>
                </li>
            </ul>

            <p class="mt-12 max-w-2xl text-sm text-chalk/55">
                Cada canal pode ter até {{ limits.teams }} times,
                {{ limits.games }} jogos, {{ limits.members }} pessoas na equipe
                e {{ limits.feeds }} jogos com narração automática ao mesmo
                tempo.
            </p>
        </section>
    </PublicShell>
</template>
