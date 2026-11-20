<script setup lang="ts">
import type { Component } from 'vue';

/**
 * Page title area used on every page: bold title, grey line under it, buttons on the right.
 *   <PageHeader title="Users" description="…"><template #actions>…buttons…</template></PageHeader>
 */
defineProps<{
    title: string;
    description?: string | null;
    icon?: Component;
}>();
</script>

<template>
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <slot name="eyebrow" />
            <h1 class="page-title flex items-center gap-2">
                <component :is="icon" v-if="icon" class="size-5 text-primary" />
                <slot name="title">{{ title }}</slot>
            </h1>
            <p v-if="description || $slots.description" class="page-subtitle">
                <slot name="description">{{ description }}</slot>
            </p>
        </div>
        <div v-if="$slots.actions" class="flex flex-wrap items-center gap-2">
            <slot name="actions" />
        </div>
    </div>
</template>
