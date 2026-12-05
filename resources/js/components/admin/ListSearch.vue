<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import { useDebounceFn } from '@vueuse/core';
import { ref, watch } from 'vue';
import { Input } from '@/components/ui/input';

/*
 * The search box of a panel list: `?busca=` in the address, back to the
 * first page, applied a moment after typing stops.
 */
const props = withDefaults(
    defineProps<{ search: string; placeholder?: string; label?: string }>(),
    { placeholder: 'Buscar', label: 'Buscar na lista' },
);

const value = ref(props.search);

watch(
    () => props.search,
    (search) => {
        if (search !== value.value.trim()) {
            value.value = search;
        }
    },
);

function apply() {
    const url = new URL(window.location.href);
    const search = value.value.trim();

    if (search === (url.searchParams.get('busca') ?? '')) {
        return;
    }

    if (search) {
        url.searchParams.set('busca', search);
    } else {
        url.searchParams.delete('busca');
    }

    url.searchParams.delete('pagina');
    router.get(
        url.pathname + url.search,
        {},
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

const applySoon = useDebounceFn(apply, 350);
</script>

<template>
    <div role="search" class="relative w-full sm:max-w-xs">
        <Search
            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
            aria-hidden="true"
        />
        <Input
            v-model="value"
            type="search"
            :placeholder="placeholder"
            :aria-label="label"
            maxlength="80"
            class="h-10 pl-9"
            @input="applySoon"
            @keydown.enter.prevent="apply"
        />
    </div>
</template>
