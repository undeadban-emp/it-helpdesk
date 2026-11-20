<script setup lang="ts">
import { cn } from '@/lib/utils';
import { computed } from 'vue';

const props = defineProps<{ value: string; label: string }>();

const tone: Record<string, string> = {
    low: 'text-zinc-500',
    normal: 'text-sky-700 dark:text-sky-400',
    high: 'text-amber-700 dark:text-amber-400',
    critical: 'text-red-700 dark:text-red-400 font-semibold',
};
const dot: Record<string, string> = {
    low: 'bg-zinc-400',
    normal: 'bg-sky-500',
    high: 'bg-amber-500',
    critical: 'bg-red-600 animate-pulse',
};

const classes = computed(() => cn('inline-flex items-center gap-1.5 whitespace-nowrap text-xs', tone[props.value]));
</script>

<template>
    <span :class="classes">
        <span :class="['size-2 rounded-full', dot[value]]" />
        {{ label }}
    </span>
</template>
