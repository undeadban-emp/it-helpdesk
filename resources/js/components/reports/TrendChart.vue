<script setup lang="ts">
import { computed, ref } from 'vue';

/**
 * Single-series column chart (tickets filed per day/month).
 * One hue, no legend (the title names the series), recessive grid,
 * hover tooltip with a full-height hit target per column.
 */
const props = defineProps<{
    points: { key: string; label: string; value: number }[];
    unit: 'day' | 'month';
}>();

const max = computed(() => Math.max(1, ...props.points.map((p) => p.value)));
// Round the axis top to a friendly number.
const axisMax = computed(() => {
    const m = max.value;
    if (m <= 5) return 5;
    const step = Math.pow(10, Math.floor(Math.log10(m)));
    return Math.ceil(m / step) * step;
});
const total = computed(() => props.points.reduce((s, p) => s + p.value, 0));
const peak = computed(() => props.points.reduce((best, p) => (p.value > best.value ? p : best), props.points[0] ?? { label: '', value: 0 }));

const hover = ref<number | null>(null);
const xLabels = computed(() => {
    const n = props.points.length;
    if (n === 0) return [];
    const idx = n <= 3 ? [...Array(n).keys()] : [0, Math.floor((n - 1) / 2), n - 1];
    return idx.map((i) => ({ i, label: props.points[i].label }));
});
</script>

<template>
    <figure class="space-y-2">
        <div class="relative flex h-52 gap-3">
            <!-- y axis -->
            <div class="flex w-6 flex-col justify-between text-right text-[11px] text-muted-foreground tabular-nums" aria-hidden="true">
                <span>{{ axisMax }}</span>
                <span>{{ axisMax / 2 }}</span>
                <span>0</span>
            </div>

            <div class="relative flex-1">
                <!-- recessive grid -->
                <div class="pointer-events-none absolute inset-0 flex flex-col justify-between" aria-hidden="true">
                    <div class="border-t border-dashed border-border/70" />
                    <div class="border-t border-dashed border-border/70" />
                    <div class="border-t border-border" />
                </div>

                <!-- columns -->
                <div
                    class="absolute inset-0 flex items-end gap-[2px]"
                    role="img"
                    :aria-label="`Tickets filed per ${unit}: ${total} in total, peak ${peak.value} on ${peak.label}.`"
                    @mouseleave="hover = null"
                >
                    <div
                        v-for="(p, i) in points"
                        :key="p.key"
                        class="group relative flex h-full flex-1 items-end"
                        @mouseenter="hover = i"
                        @focus="hover = i"
                        @blur="hover = null"
                        tabindex="0"
                    >
                        <div
                            class="w-full rounded-t-[4px] bg-[#24997c] transition-opacity dark:bg-[#48b594]"
                            :class="hover !== null && hover !== i ? 'opacity-40' : ''"
                            :style="{ height: p.value ? `${Math.max(2, (p.value / axisMax) * 100)}%` : '0' }"
                        />
                        <div
                            v-if="hover === i"
                            class="pointer-events-none absolute bottom-full left-1/2 z-10 mb-1 -translate-x-1/2 rounded-md border bg-popover px-2.5 py-1.5 text-xs whitespace-nowrap text-popover-foreground shadow-md"
                        >
                            <div class="text-muted-foreground">{{ p.label }}</div>
                            <div class="font-semibold tabular-nums">{{ p.value }} ticket{{ p.value === 1 ? '' : 's' }}</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- x labels -->
        <div class="relative ml-9 h-4 text-[11px] text-muted-foreground" aria-hidden="true">
            <span
                v-for="l in xLabels"
                :key="l.i"
                class="absolute -translate-x-1/2 whitespace-nowrap first:translate-x-0 last:-translate-x-full"
                :style="{ left: `${points.length > 1 ? (l.i / (points.length - 1)) * 100 : 0}%` }"
            >
                {{ l.label }}
            </span>
        </div>

        <!-- table view for screen readers -->
        <table class="sr-only">
            <caption>Tickets filed per {{ unit }}</caption>
            <tr v-for="p in points" :key="p.key">
                <th scope="row">{{ p.label }}</th>
                <td>{{ p.value }}</td>
            </tr>
        </table>
    </figure>
</template>
