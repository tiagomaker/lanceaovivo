<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

defineOptions({ inheritAttrs: false });

const props = defineProps<{ class?: HTMLAttributes['class'] }>();

const model = defineModel<string | number | null>();
</script>

<template>
    <select
        v-bind="$attrs"
        v-model="model"
        :class="
            cn(
                'h-9 w-full min-w-0 rounded-md border border-input bg-transparent px-2.5 py-1 text-base shadow-xs transition-[color,box-shadow] outline-none disabled:cursor-not-allowed disabled:opacity-50 md:text-sm dark:bg-input/30',
                'focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50',
                'aria-invalid:border-destructive aria-invalid:ring-destructive/20',
                '[&>option]:bg-popover [&>option]:text-popover-foreground',
                props.class,
            )
        "
    >
        <slot />
    </select>
</template>
