<script setup lang="ts">
import { computed, ref } from 'vue';

/**
 * Ranked bar list ("meter list"): name, aligned bar, value per row.
 * One hue for ranked bars; values are always printed, so identity never
 * depends on color. Hover adds the share of total.
 */
const props = withDefaults(defineProps<{ rows: { label: string; value: number }[]; empty?: string }>(), {
    empty: 'No data for this period.',
});

const max = computed(() => Math.max(1, ...props.rows.map((r) => r.value)));
const total = computed(() => props.rows.reduce((s, r) => s + r.value, 0));
const hover = ref<number | null>(null);
const share = (v: number) => (total.value ? Math.round((v / total.value) * 100) : 0);
</script>

<template>
    <ul v-if="rows.length && total > 0" class="space-y-2.5" @mouseleave="hover = null">
        <li
            v-for="(r, i) in rows"
            :key="r.label"
            class="relative grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1 text-sm sm:grid-cols-[minmax(0,11rem)_1fr_auto]"
            tabindex="0"
            @mouseenter="hover = i"
            @focus="hover = i"
            @blur="hover = null"
        >
            <span class="truncate" :title="r.label">{{ r.label }}</span>
            <span class="order-last col-span-2 h-2.5 rounded-full bg-muted sm:order-none sm:col-span-1">
                <span
                    class="block h-full rounded-full bg-[#24997c] transition-opacity dark:bg-[#48b594]"
                    :class="hover !== null && hover !== i ? 'opacity-40' : ''"
                    :style="{ width: r.value ? `${Math.max(2, (r.value / max) * 100)}%` : '0' }"
                />
            </span>
            <span class="text-right font-medium tabular-nums">{{ r.value }}</span>
            <span
                v-if="hover === i"
                class="pointer-events-none absolute -top-7 right-0 z-10 rounded-md border bg-popover px-2 py-1 text-xs whitespace-nowrap text-popover-foreground shadow-md"
            >
                {{ r.value }} of {{ total }} · {{ share(r.value) }}%
            </span>
        </li>
    </ul>
    <p v-else class="py-6 text-center text-sm text-muted-foreground">{{ empty }}</p>
</template>
