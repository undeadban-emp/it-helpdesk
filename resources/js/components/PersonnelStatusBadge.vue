<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{ value: string; label: string }>();

// Soft badge with a dot (see .badge-soft in app.css).
const tone: Record<string, string> = {
    pending: 'badge-warning',
    approved: 'badge-info',
    assigned: 'badge-violet',
    completed: 'badge-success',
    declined: 'badge-danger',
    cancelled: 'badge-neutral line-through',
};

const classes = computed(() => ['badge-soft', tone[props.value] ?? 'badge-neutral']);
</script>

<template>
    <span :class="classes">{{ label }}</span>
</template>
