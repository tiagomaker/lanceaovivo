<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';

const page = usePage();
// A channel's panel carries the channel's name; the main panel the app's.
const name = page.props.userChannel?.name ?? page.props.name;
</script>

<template>
    <div
        class="relative flex aspect-square size-8 items-center justify-center rounded-md bg-sidebar-primary text-sidebar-primary-foreground"
    >
        <AppLogoIcon class="size-5" />
        <span
            aria-hidden="true"
            class="absolute -top-0.5 -right-0.5 size-2.5 rounded-full bg-red-600 ring-2 ring-sidebar"
        />
    </div>
    <div class="ml-1 grid flex-1 text-left text-sm">
        <span class="mb-0.5 truncate leading-tight font-semibold">{{
            name
        }}</span>
        <span
            v-if="page.props.userChannel"
            class="truncate text-xs leading-tight opacity-70"
            >no Lance ao Vivo</span
        >
    </div>
</template>
