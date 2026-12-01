<script setup lang="ts">
import { useConnectionStatus } from '@laravel/echo-vue';
import { computed } from 'vue';

const status = useConnectionStatus();

const view = computed(() => {
    switch (status.value) {
        case 'connected':
            return {
                label: 'Atualizando ao vivo',
                dot: 'bg-emerald-400 live-dot',
            };
        case 'connecting':
        case 'reconnecting':
            return { label: 'Reconectando…', dot: 'bg-flood' };
        default:
            return { label: 'Atualizando a cada 15 s', dot: 'bg-chalk/40' };
    }
});
</script>

<template>
    <span
        class="inline-flex items-center gap-2 rounded-full border border-white/10 bg-white/5 px-3 py-1 text-xs text-chalk/80"
        role="status"
        aria-live="polite"
    >
        <span class="size-2 rounded-full" :class="view.dot" />
        {{ view.label }}
    </span>
</template>
