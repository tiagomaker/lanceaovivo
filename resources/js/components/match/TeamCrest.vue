<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue';
import { crestShape } from '@/lib/crest';
import { readableOn } from '@/lib/match';
import type { Team } from '@/types';

const props = defineProps<{
    team: Pick<
        Team,
        'short_name' | 'primary_color' | 'secondary_color' | 'name'
    > &
        Partial<Pick<Team, 'crest_shape' | 'crest_url'>>;
}>();

const emit = defineEmits<{ imageLoad: []; imageError: [] }>();

const clip = `crest-${useId()}`;
const ink = computed(() => readableOn(props.team.primary_color));
const shape = computed(() => crestShape(props.team.crest_shape));

// An official image wins; if it fails to load, the drawn crest takes its place.
const failed = ref(false);
watch(
    () => props.team.crest_url,
    () => (failed.value = false),
);

function onError() {
    failed.value = true;
    emit('imageError');
}
</script>

<template>
    <img
        v-if="team.crest_url && !failed"
        :src="team.crest_url"
        :alt="`Escudo do ${team.name}`"
        referrerpolicy="no-referrer"
        draggable="false"
        class="shrink-0 object-contain"
        @load="emit('imageLoad')"
        @error="onError"
    />
    <svg
        v-else
        viewBox="0 0 40 46"
        role="img"
        :aria-label="`Escudo do ${team.name}`"
        class="shrink-0"
    >
        <defs>
            <clipPath :id="clip">
                <path :d="shape.path" />
            </clipPath>
        </defs>
        <g :clip-path="`url(#${clip})`">
            <rect width="40" height="46" :fill="team.primary_color" />
            <rect
                width="40"
                :height="shape.band"
                :fill="team.secondary_color"
            />
            <rect
                :y="shape.band"
                width="40"
                height="1.4"
                :fill="ink"
                opacity="0.25"
            />
        </g>
        <path
            :d="shape.path"
            fill="none"
            stroke="rgba(255,255,255,.55)"
            stroke-width="1.4"
        />
        <text
            x="20"
            :y="shape.textY"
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
