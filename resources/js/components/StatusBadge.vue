<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{ value: string; label: string }>();

// Soft badge with a dot (see .badge-soft in app.css).
const tone: Record<string, string> = {
    submitted: 'badge-info',
    acknowledged: 'badge-violet',
    on_hold: 'badge-warning',
    resolved: 'badge-success',
    cancelled: 'badge-neutral line-through',
};

const classes = computed(() => ['badge-soft', tone[props.value] ?? 'badge-neutral']);
</script>

<template>
    <span :class="classes">{{ label }}</span>
</template>
