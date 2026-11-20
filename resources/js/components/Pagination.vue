<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

defineProps<{
    links: { url: string | null; label: string; active: boolean }[];
    from: number | null;
    to: number | null;
    total: number;
}>();

// Laravel labels: "&laquo; Previous", "Next &raquo;" → arrows only.
const label = (raw: string) => (raw.includes('Previous') ? '‹' : raw.includes('Next') ? '›' : raw);
</script>

<template>
    <div v-if="total > 0" class="flex flex-col items-center justify-between gap-3 text-[12.5px] sm:flex-row">
        <p class="text-muted-foreground">
            Showing <span class="font-semibold text-foreground">{{ from }}–{{ to }}</span> of
            <span class="font-semibold text-foreground">{{ total }}</span>
        </p>
        <nav v-if="links.length > 3" class="flex flex-wrap items-center gap-1" aria-label="Pages">
            <template v-for="(link, i) in links" :key="i">
                <Link
                    v-if="link.url"
                    :href="link.url"
                    preserve-scroll
                    :class="[
                        'flex h-7 min-w-7 items-center justify-center rounded-[5px] border px-2 font-medium transition-colors',
                        link.active
                            ? 'border-primary bg-primary text-primary-foreground'
                            : 'border-input bg-card hover:border-primary hover:bg-primary hover:text-primary-foreground',
                    ]"
                >
                    <span v-html="label(link.label)" />
                </Link>
                <span
                    v-else
                    class="flex h-7 min-w-7 items-center justify-center rounded-[5px] border border-input bg-card px-2 text-muted-foreground opacity-50"
                    v-html="label(link.label)"
                />
            </template>
        </nav>
    </div>
</template>
