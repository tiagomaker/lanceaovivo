<script setup lang="ts">
import { computed, useId } from 'vue';
import { readableOn } from '@/lib/match';
import type { Team } from '@/types';

const props = defineProps<{
    team: Pick<Team, 'short_name' | 'primary_color' | 'secondary_color' | 'name'>;
}>();

const clip = `crest-${useId()}`;
const ink = computed(() => readableOn(props.team.primary_color));
</script>

<template>
    <svg viewBox="0 0 40 46" role="img" :aria-label="`Escudo do ${team.name}`" class="shrink-0">
        <defs>
            <clipPath :id="clip">
                <path d="M20 1.5 37.5 6v16.5c0 11.2-7.4 18.4-17.5 22-10.1-3.6-17.5-10.8-17.5-22V6Z" />
            </clipPath>
        </defs>
        <g :clip-path="`url(#${clip})`">
            <rect width="40" height="46" :fill="team.primary_color" />
            <rect width="40" height="12" :fill="team.secondary_color" />
            <rect y="12" width="40" height="1.4" :fill="ink" opacity="0.25" />
        </g>
        <path
            d="M20 1.5 37.5 6v16.5c0 11.2-7.4 18.4-17.5 22-10.1-3.6-17.5-10.8-17.5-22V6Z"
            fill="none"
            stroke="rgba(255,255,255,.55)"
            stroke-width="1.4"
        />
        <text
            x="20"
            y="31"
            text-anchor="middle"
            :fill="ink"
            font-family="Big Shoulders Display, sans-serif"
            font-weight="800"
            :font-size="team.short_name.length > 3 ? 11 : 13"
            letter-spacing="0.4"
        >
            {{ team.short_name }}
        </text>
    </svg>
</template>
