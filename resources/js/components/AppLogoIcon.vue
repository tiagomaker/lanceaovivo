<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <!-- Lance ao Vivo mark: a match ball, drawn in currentColor. -->
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 40 40"
        :class="className"
        v-bind="$attrs"
    >
        <g
            fill="none"
            stroke="currentColor"
            stroke-linejoin="round"
            stroke-linecap="round"
        >
            <circle cx="20" cy="20" r="17.5" stroke-width="3" />
            <path
                stroke-width="2.4"
                d="M20 13.2v-10M26.5 17.9l9.5-3.1M24 25.5l5.9 8.1M16 25.5l-5.9 8.1M13.5 17.9 4 14.8"
            />
        </g>
        <path fill="currentColor" d="m20 12.4 7.6 5.5-2.9 8.9h-9.4l-2.9-8.9Z" />
    </svg>
</template>
