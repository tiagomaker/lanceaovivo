<script setup lang="ts">
import TeamCrest from '@/components/match/TeamCrest.vue';
import type { Team } from '@/types';

defineProps<{ team: Team | null; score: string }>();
</script>

<template>
    <Transition
        leave-active-class="transition-opacity duration-300"
        leave-to-class="opacity-0"
    >
        <div
            v-if="team"
            class="pointer-events-none fixed inset-0 z-50 grid place-items-center bg-pitch-deep/70 backdrop-blur-sm"
            role="alert"
        >
            <div
                class="flex flex-col items-center gap-4 text-center"
                style="animation: goal-flash 3.2s ease-out both"
            >
                <TeamCrest :team="team" class="h-24 w-20 drop-shadow-xl" />
                <p
                    class="font-display text-[clamp(5rem,22vw,12rem)] leading-[0.8] font-black tracking-wide text-flood"
                    style="text-shadow: 0 6px 40px rgba(242, 179, 61, 0.45)"
                >
                    GOL!
                </p>
                <p class="text-lg font-semibold">{{ team.name }}</p>
                <p class="font-display text-4xl font-bold">{{ score }}</p>
            </div>
        </div>
    </Transition>
</template>
