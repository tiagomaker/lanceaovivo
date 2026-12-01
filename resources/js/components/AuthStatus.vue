<script setup lang="ts">
import { CircleCheck } from '@lucide/vue';

defineProps<{
    message?: string;
}>();
</script>

<template>
    <p
        v-if="message"
        role="status"
        class="mb-6 flex gap-2.5 rounded-lg border border-flood/30 bg-flood/10 px-3.5 py-3 text-sm leading-snug text-chalk"
    >
        <CircleCheck
            class="mt-px size-4 shrink-0 text-flood"
            aria-hidden="true"
        />
        <span>{{ message }}</span>
    </p>
</template>
