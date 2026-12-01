<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import ConnectionPill from '@/components/match/ConnectionPill.vue';
import { home, login } from '@/routes';
import { index as adminGames } from '@/routes/admin/games';

const page = usePage();
const signedIn = computed(() => Boolean(page.props.auth?.user));
</script>

<template>
    <div class="flex min-h-svh flex-col bg-pitch-deep text-chalk">
        <a
            href="#conteudo"
            class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-md focus:bg-flood focus:px-3 focus:py-2 focus:text-pitch-deep"
        >
            Pular para o conteúdo
        </a>

        <header
            class="sticky top-0 z-40 border-b border-white/[0.08] bg-pitch-deep/85 backdrop-blur supports-[backdrop-filter]:bg-pitch-deep/70"
        >
            <div
                class="mx-auto flex h-16 max-w-6xl items-center gap-4 px-4 sm:px-6"
            >
                <Link
                    :href="home()"
                    class="group flex items-center gap-2.5 rounded-md focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-flood"
                >
                    <AppLogoIcon
                        class="size-7 text-flood transition-transform duration-500 group-hover:rotate-[72deg]"
                    />
                    <span
                        class="font-display text-2xl leading-none font-extrabold tracking-wide whitespace-nowrap"
                    >
                        Lance<span class="text-chalk/55"> ao </span>Vivo
                    </span>
                </Link>

                <div class="ml-auto flex items-center gap-3">
                    <div class="hidden sm:block"><ConnectionPill /></div>
                    <Link
                        :href="signedIn ? adminGames() : login()"
                        class="rounded-md px-3 py-1.5 text-sm font-medium text-chalk/75 transition-colors hover:bg-white/5 hover:text-chalk focus-visible:outline-2 focus-visible:outline-flood"
                    >
                        {{ signedIn ? 'Painel de narração' : 'Entrar' }}
                    </Link>
                </div>
            </div>
        </header>

        <main id="conteudo" class="flex-1">
            <slot />
        </main>

        <footer class="border-t border-white/[0.08]">
            <div
                class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-6 text-sm text-chalk/50 sm:px-6"
            >
                <span>Lance ao Vivo. Narração escrita, minuto a minuto.</span>
                <ConnectionPill class="sm:hidden" />
                <span>Horários de Brasília</span>
            </div>
        </footer>
    </div>
</template>
