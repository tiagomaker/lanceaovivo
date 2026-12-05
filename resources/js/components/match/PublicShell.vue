<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import ConnectionPill from '@/components/match/ConnectionPill.vue';
import { dashboard, home, login, news } from '@/routes';
import type { ChannelSummary } from '@/types';

// A channel's pages carry its name; the logo then leads to the channel.

const page = usePage();
const signedIn = computed(() => Boolean(page.props.auth?.user));

// The main site's sections. Channel pages and the hosted domain have their own.
const props = defineProps<{ channel?: ChannelSummary | null }>();
const showMenu = computed(() => !props.channel && !page.props.hosted?.active);
const path = computed(() => page.url.split(/[?#]/)[0]);
const menu = computed(() => [
    {
        label: 'Jogos',
        href: home().url,
        active: path.value === '/',
        anchor: false,
    },
    {
        label: 'Notícias',
        href: news().url,
        active: path.value.startsWith('/noticias'),
        anchor: false,
    },
    // A plain link: on the home page the browser just scrolls to the form.
    {
        label: 'Contato',
        href: `${home().url}#contato`,
        active: false,
        anchor: true,
    },
]);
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
                    :href="channel ? channel.url : home()"
                    class="group flex min-w-0 items-center gap-2.5 rounded-md focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-flood"
                >
                    <AppLogoIcon
                        class="size-7 shrink-0 text-flood transition-transform duration-500 group-hover:rotate-[72deg]"
                    />
                    <span
                        v-if="channel"
                        class="truncate font-display text-2xl leading-none font-extrabold tracking-wide"
                    >
                        {{ channel.name }}
                    </span>
                    <span
                        v-else
                        class="font-display text-2xl leading-none font-extrabold tracking-wide whitespace-nowrap"
                    >
                        Lance<span class="text-chalk/55"> ao </span>Vivo
                    </span>
                </Link>

                <nav
                    v-if="showMenu"
                    aria-label="Seções do site"
                    class="ml-4 hidden items-center gap-1 sm:flex"
                >
                    <component
                        :is="item.anchor ? 'a' : Link"
                        v-for="item in menu"
                        :key="item.label"
                        :href="item.href"
                        :aria-current="item.active ? 'page' : undefined"
                        class="rounded-md px-3 py-1.5 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-flood"
                        :class="
                            item.active
                                ? 'text-flood'
                                : 'text-chalk/75 hover:bg-white/5 hover:text-chalk'
                        "
                    >
                        {{ item.label }}
                    </component>
                </nav>

                <div class="ml-auto flex items-center gap-3">
                    <div class="hidden sm:block"><ConnectionPill /></div>
                    <Link
                        :href="signedIn ? dashboard() : login()"
                        class="rounded-md px-3 py-1.5 text-sm font-medium text-chalk/75 transition-colors hover:bg-white/5 hover:text-chalk focus-visible:outline-2 focus-visible:outline-flood"
                    >
                        {{ signedIn ? 'Painel de narração' : 'Entrar' }}
                    </Link>
                </div>
            </div>

            <!-- On phones the sections get a row of their own under the logo. -->
            <nav
                v-if="showMenu"
                aria-label="Seções do site"
                class="flex border-t border-white/[0.06] px-2 sm:hidden"
            >
                <component
                    :is="item.anchor ? 'a' : Link"
                    v-for="item in menu"
                    :key="item.label"
                    :href="item.href"
                    :aria-current="item.active ? 'page' : undefined"
                    class="flex-1 border-b-2 py-2.5 text-center text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-flood"
                    :class="
                        item.active
                            ? 'border-flood text-flood'
                            : 'border-transparent text-chalk/70 hover:text-chalk'
                    "
                >
                    {{ item.label }}
                </component>
            </nav>
        </header>

        <main id="conteudo" class="flex-1">
            <slot />
        </main>

        <footer class="border-t border-white/[0.08]">
            <div
                class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-6 text-sm text-chalk/50 sm:px-6"
            >
                <span v-if="channel"
                    >{{ channel.name }} narra no
                    <Link
                        :href="home()"
                        class="underline-offset-4 hover:text-chalk hover:underline"
                        >Lance ao Vivo</Link
                    >. Crie o seu canal também.</span
                >
                <span v-else
                    >Lance ao Vivo. Narração escrita, minuto a minuto.</span
                >
                <ConnectionPill class="sm:hidden" />
                <span>Horários de Brasília</span>
            </div>
        </footer>
    </div>
</template>
