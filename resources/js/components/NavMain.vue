<script setup lang="ts">
import { SidebarGroup, SidebarGroupLabel, SidebarMenu, SidebarMenuBadge, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem } from '@/types';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

export type NavAccent = 'slate' | 'blue' | 'violet' | 'emerald' | 'amber';

const props = withDefaults(
    defineProps<{
        items: NavItem[];
        label?: string;
        /** Small colour marker next to the group label, so each module is easy to spot. */
        accent?: NavAccent;
        /** The one href that should be highlighted, decided by AppSidebar across all groups. */
        activeHref?: string | null;
    }>(),
    { label: '', accent: 'slate', activeHref: null },
);

// The sidebar is dark: links are soft white, the active link gets a brand-green bar.
const markers: Record<NavAccent, string> = {
    slate: 'bg-white/40',
    blue: 'bg-sky-400',
    violet: 'bg-violet-400',
    emerald: 'bg-emerald-400',
    amber: 'bg-amber-400',
};
const badges: Record<NavAccent, string> = {
    slate: 'bg-primary text-primary-foreground',
    blue: 'bg-primary text-primary-foreground',
    violet: 'bg-amber-500 text-white',
    emerald: 'bg-primary text-primary-foreground',
    amber: 'bg-amber-500 text-white',
};
const marker = computed(() => markers[props.accent]);
const badge = computed(() => badges[props.accent]);
</script>

<template>
    <SidebarGroup class="px-3 py-1.5">
        <SidebarGroupLabel v-if="label" class="gap-2 px-2 text-[10.5px] font-semibold uppercase tracking-[0.08em] text-sidebar-foreground/55">
            <span :class="['size-1.5 rounded-full', marker]" />
            {{ label }}
        </SidebarGroupLabel>
        <SidebarMenu class="gap-0.5">
            <SidebarMenuItem v-for="item in items" :key="item.href">
                <SidebarMenuButton
                    as-child
                    :is-active="item.href === activeHref"
                    :tooltip="item.title"
                    class="relative h-9 px-2.5 text-[13px] font-medium text-sidebar-foreground transition-colors hover:bg-sidebar-accent hover:text-white data-[active=true]:bg-sidebar-accent data-[active=true]:font-semibold data-[active=true]:text-white data-[active=true]:before:absolute data-[active=true]:before:inset-y-1.5 data-[active=true]:before:left-0 data-[active=true]:before:w-[3px] data-[active=true]:before:rounded-r data-[active=true]:before:bg-primary"
                >
                    <Link :href="item.href">
                        <component :is="item.icon" class="opacity-80" />
                        <span>{{ item.title }}</span>
                    </Link>
                </SidebarMenuButton>
                <SidebarMenuBadge v-if="item.badge" :class="['top-2 rounded-full px-1.5 text-[10.5px] font-semibold', badge]">{{
                    item.badge
                }}</SidebarMenuBadge>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
