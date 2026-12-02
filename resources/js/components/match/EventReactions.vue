<script setup lang="ts">
const props = defineProps<{
    emojis: Record<string, string>;
    counts: Record<string, number> | undefined;
    mine: Set<string>;
    eventId: number;
    disabled?: boolean;
}>();

const emit = defineEmits<{ toggle: [emoji: string] }>();

const picked = (key: string) => props.mine.has(`${props.eventId}:${key}`);
</script>

<template>
    <div
        class="mt-2 flex flex-wrap gap-1.5"
        role="group"
        aria-label="Reagir ao lance"
    >
        <button
            v-for="(symbol, key) in emojis"
            :key="key"
            type="button"
            :disabled="disabled"
            :aria-pressed="picked(key)"
            :aria-label="`Reagir com ${symbol}${counts?.[key] ? `, ${counts[key]} reações` : ''}`"
            class="inline-flex h-7 items-center gap-1 rounded-full border px-2 text-sm tabular-nums transition focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-flood disabled:cursor-not-allowed"
            :class="
                picked(key)
                    ? 'border-flood/70 bg-flood/15 text-chalk'
                    : counts?.[key]
                      ? 'border-white/15 text-chalk/80 hover:border-white/30'
                      : 'border-transparent text-chalk/50 opacity-60 grayscale hover:opacity-100 hover:grayscale-0'
            "
            @click="emit('toggle', key)"
        >
            <span aria-hidden="true">{{ symbol }}</span>
            <span v-if="counts?.[key]" class="text-xs">{{ counts[key] }}</span>
        </button>
    </div>
</template>
