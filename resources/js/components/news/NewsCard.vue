<script setup lang="ts">
import { ExternalLink } from '@lucide/vue';
import { timeAgo } from '@/lib/news';
import type { NewsItem } from '@/types';

defineProps<{ item: NewsItem }>();
</script>

<template>
    <a
        :href="item.url"
        target="_blank"
        rel="noopener noreferrer"
        class="group flex h-full gap-3 rounded-xl border border-white/10 bg-white/[0.03] p-3 transition-colors hover:border-white/20 hover:bg-white/[0.06] focus-visible:outline-2 focus-visible:outline-flood"
    >
        <img
            v-if="item.image"
            :src="item.image"
            alt=""
            loading="lazy"
            referrerpolicy="no-referrer"
            class="size-20 shrink-0 rounded-lg object-cover"
            @error="($event.target as HTMLImageElement).remove()"
        />
        <span class="flex min-w-0 flex-col">
            <span
                class="line-clamp-3 font-semibold break-words group-hover:underline"
                >{{ item.title }}</span
            >
            <span
                class="mt-auto flex flex-wrap items-center gap-x-1.5 pt-1 text-xs text-chalk/55"
            >
                {{ item.source }} ·
                <time :datetime="item.published_at">{{
                    timeAgo(item.published_at)
                }}</time>
                <ExternalLink class="size-3" aria-hidden="true" />
                <span class="sr-only">(abre em outra aba)</span>
            </span>
        </span>
    </a>
</template>
