<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div
        class="auth-pitch dark flex min-h-svh flex-col bg-pitch-deep font-sans text-chalk"
    >
        <a
            href="#conteudo"
            class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-md focus:bg-flood focus:px-3 focus:py-2 focus:text-pitch-deep"
        >
            Pular para o conteúdo
        </a>

        <header class="border-b border-white/[0.08]">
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

                <Link
                    :href="home()"
                    class="ml-auto rounded-md px-3 py-1.5 text-sm font-medium text-chalk/75 transition-colors hover:bg-white/5 hover:text-chalk focus-visible:outline-2 focus-visible:outline-flood"
                >
                    Ver os jogos
                </Link>
            </div>
        </header>

        <main
            id="conteudo"
            class="pitch-stripes relative isolate flex flex-1 items-center justify-center overflow-hidden bg-pitch px-4 py-12 sm:py-16"
        >
            <!-- Halfway line and centre circle: the form takes the kick-off spot. -->
            <div
                aria-hidden="true"
                class="pointer-events-none absolute inset-0 -z-10"
            >
                <div
                    class="absolute inset-y-0 left-1/2 w-0.5 -translate-x-1/2 bg-white/[0.07]"
                />
                <div
                    class="absolute top-1/2 left-1/2 size-[min(36rem,130vw)] -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white/[0.07]"
                />
            </div>

            <section
                class="w-full max-w-[25rem] rounded-xl border border-white/10 bg-pitch-deep px-6 py-8 shadow-[0_40px_90px_-40px_rgb(0_0_0/0.75)] sm:px-8"
                :aria-labelledby="title ? 'auth-title' : undefined"
            >
                <div class="mb-7">
                    <h1
                        v-if="title"
                        id="auth-title"
                        class="font-display text-[2.5rem] leading-[0.95] font-black text-balance"
                    >
                        {{ title }}
                    </h1>
                    <p
                        v-if="description"
                        class="mt-3 text-[0.9375rem] leading-relaxed text-pretty text-chalk/70"
                    >
                        {{ description }}
                    </p>
                </div>

                <slot />
            </section>
        </main>

        <footer class="border-t border-white/[0.08]">
            <div
                class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-6 text-sm text-chalk/50 sm:px-6"
            >
                <span>Lance ao Vivo. Narração escrita, minuto a minuto.</span>
                <span>Área restrita aos narradores</span>
            </div>
        </footer>
    </div>
</template>
