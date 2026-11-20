<script setup lang="ts">
import AppLogoIcon from '@/components/AppLogoIcon.vue';

interface Props {
    class?: string;
}

defineProps<Props>();
</script>

<template>
    <div class="flex aspect-square size-8 items-center justify-center rounded-md bg-gradient-to-br from-emerald-500 to-primary text-white shadow-md">
        <AppLogoIcon class="size-5 fill-current" />
    </div>
    <div class="ml-1 grid flex-1 text-left leading-tight">
        <span class="truncate text-[14px] font-bold tracking-tight text-white">IT Helpdesk</span>
        <span class="truncate text-[10.5px] font-medium text-sidebar-foreground/70">Support &amp; Services</span>
    </div>
</template>
