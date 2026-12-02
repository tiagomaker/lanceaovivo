<script setup lang="ts">
import { computed, ref } from 'vue';

export type BarPoint = {
    key: string;
    /** Under the bar (only some are shown, see tickEvery). */
    tick: string;
    /** Tooltip title and table row. */
    label: string;
    value: number;
    /** Extra tooltip / table lines, e.g. "Pico online: 12". */
    details?: string[];
};

const props = withDefaults(
    defineProps<{
        points: BarPoint[];
        /** What the bars count, for the tooltip, the table and screen readers. */
        unit: string;
        tickEvery?: number;
        height?: number;
    }>(),
    { tickEvery: 1, height: 160 },
);

const number = new Intl.NumberFormat('pt-BR');
const max = computed(() => Math.max(1, ...props.points.map((p) => p.value)));
const total = computed(() => props.points.reduce((sum, p) => sum + p.value, 0));
const active = ref<number | null>(null);
const activePoint = computed(() =>
    active.value === null ? null : props.points[active.value],
);
const showTable = ref(false);
</script>

<template>
    <div>
        <div
            class="relative"
            role="img"
            :aria-label="`${number.format(total)} ${unit} no período`"
            @mouseleave="active = null"
        >
            <!-- Recessive scale: the top value and a mid line. -->
            <div
                class="pointer-events-none absolute inset-x-0 top-0 flex items-center gap-2 text-[11px] text-muted-foreground tabular-nums"
            >
                <span>{{ number.format(max) }}</span>
                <span class="h-px flex-1 border-t border-dashed" />
            </div>
            <div
                class="pointer-events-none absolute inset-x-0 border-t border-dashed opacity-60"
                :style="{ top: `${16 + (height - 16) / 2}px` }"
            />

            <div
                class="flex items-end gap-0.5 border-b pt-4"
                :style="{ height: `${height}px` }"
            >
                <div
                    v-for="(point, i) in points"
                    :key="point.key"
                    class="flex h-full min-w-0 flex-1 cursor-default items-end"
                    @mouseenter="active = i"
                >
                    <div
                        class="w-full rounded-t-[4px] transition-colors"
                        :class="
                            active === i
                                ? 'bg-primary'
                                : 'bg-primary/70 dark:bg-primary/80'
                        "
                        :style="{
                            height: point.value
                                ? `max(2px, ${(point.value / max) * 100}%)`
                                : '0',
                        }"
                    />
                </div>
            </div>

            <div class="flex gap-0.5 pt-1 text-[11px] text-muted-foreground">
                <span
                    v-for="(point, i) in points"
                    :key="point.key"
                    class="min-w-0 flex-1 overflow-visible text-center whitespace-nowrap"
                    >{{ i % tickEvery === 0 ? point.tick : '' }}</span
                >
            </div>

            <div
                v-if="activePoint && active !== null"
                class="pointer-events-none absolute top-0 z-10 w-max max-w-52 rounded-md border bg-popover px-2.5 py-1.5 text-xs shadow-md"
                :style="{
                    left: `${((active + 0.5) / points.length) * 100}%`,
                    transform: `translateX(${active > points.length / 2 ? '-105%' : '5%'})`,
                }"
            >
                <p class="font-semibold">{{ activePoint.label }}</p>
                <p class="tabular-nums">
                    {{ number.format(activePoint.value) }} {{ unit }}
                </p>
                <p
                    v-for="line in activePoint.details ?? []"
                    :key="line"
                    class="text-muted-foreground tabular-nums"
                >
                    {{ line }}
                </p>
            </div>
        </div>

        <button
            type="button"
            class="mt-2 text-xs text-muted-foreground underline-offset-2 hover:underline"
            :aria-expanded="showTable"
            @click="showTable = !showTable"
        >
            {{ showTable ? 'Esconder tabela' : 'Ver como tabela' }}
        </button>
        <div
            v-if="showTable"
            class="mt-2 max-h-64 overflow-auto rounded-md border"
        >
            <table class="w-full text-xs">
                <thead class="sticky top-0 bg-muted text-left">
                    <tr>
                        <th class="px-2 py-1 font-medium">Período</th>
                        <th class="px-2 py-1 text-right font-medium capitalize">
                            {{ unit }}
                        </th>
                        <th
                            v-if="points.some((p) => p.details?.length)"
                            class="px-2 py-1 font-medium"
                        />
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr v-for="point in points" :key="point.key">
                        <td class="px-2 py-1">{{ point.label }}</td>
                        <td class="px-2 py-1 text-right tabular-nums">
                            {{ number.format(point.value) }}
                        </td>
                        <td
                            v-if="points.some((p) => p.details?.length)"
                            class="px-2 py-1 text-muted-foreground"
                        >
                            {{ point.details?.join(' · ') }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
