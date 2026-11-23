<script setup lang="ts">
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import {
    BarChart3,
    Briefcase,
    CalendarDays,
    ClipboardList,
    History,
    LayoutGrid,
    ListChecks,
    PlusCircle,
    Smartphone,
    Tags,
    Ticket,
    UserPlus,
    Users,
} from 'lucide-vue-next';
import { computed } from 'vue';
import AppLogo from './AppLogo.vue';

const page = usePage<SharedData>();
const auth = computed(() => page.props.auth);

const overviewItems = computed<NavItem[]>(() => [
    { title: 'Dashboard', href: '/dashboard', icon: LayoutGrid },
    ...(auth.value.is_staff ? [{ title: auth.value.can_dispatch ? 'Reports' : 'My Report', href: '/reports', icon: BarChart3 }] : []),
]);

// Module 1: problem tickets (blue)
const ticketItems = computed<NavItem[]>(() => [
    // Only technicians take tickets, so only they get My Jobs (admins/dispatchers use the Ticket Board).
    ...(auth.value.is_technician ? [{ title: 'My Jobs', href: '/tech/jobs', icon: Briefcase, badge: page.props.pool_count }] : []),
    { title: auth.value.is_staff ? 'All Tickets' : 'My Tickets', href: '/tickets', icon: Ticket },
    { title: 'New Ticket', href: '/tickets/create', icon: PlusCircle },
]);

// Module 2: personnel requests for events (violet)
const personnelItems = computed<NavItem[]>(() => [
    {
        title: auth.value.is_staff ? 'All Requests' : 'My Requests',
        href: '/personnel-requests',
        icon: ClipboardList,
        badge: page.props.personnel_pending_count,
    },
    { title: 'Request Personnel', href: '/personnel-requests/create', icon: UserPlus },
    ...(auth.value.is_staff ? [{ title: 'Event Calendar', href: '/personnel-requests/calendar', icon: CalendarDays }] : []),
]);

const adminItems = computed<NavItem[]>(() => [
    ...(auth.value.can_dispatch ? [{ title: 'Ticket Board', href: '/dispatch/board', icon: ListChecks }] : []),
    ...(auth.value.is_admin
        ? [
              { title: 'Users', href: '/admin/users', icon: Users },
              { title: 'Categories', href: '/admin/categories', icon: Tags },
              { title: 'Audit Log', href: '/admin/audit-logs', icon: History },
              { title: 'Android App', href: '/admin/app-releases', icon: Smartphone },
          ]
        : []),
]);

/**
 * Exactly one link is highlighted: the longest href that matches the current path.
 * So /tickets/IT-2026-00001 → "All Tickets", /tickets/create → "New Ticket",
 * /personnel-requests/PR-2026-00001 → "All Requests", /personnel-requests/calendar → "Event Calendar".
 */
const activeHref = computed(() => {
    const path = page.url.split('?')[0];
    const hrefs = [...overviewItems.value, ...ticketItems.value, ...personnelItems.value, ...adminItems.value].map((i) => i.href);
    return hrefs.filter((h) => path === h || path.startsWith(h + '/')).sort((a, b) => b.length - a.length)[0] ?? null;
});
</script>

<template>
    <Sidebar collapsible="icon" variant="sidebar" class="border-r-0">
        <SidebarHeader class="border-b border-sidebar-border px-3 py-3">
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="route('dashboard')">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent class="gap-0 py-2">
            <NavMain :items="overviewItems" :active-href="activeHref" />
            <NavMain label="Tickets" accent="blue" :items="ticketItems" :active-href="activeHref" />
            <NavMain label="Personnel Requests" accent="violet" :items="personnelItems" :active-href="activeHref" />
            <template v-if="adminItems.length">
                <NavMain label="Dispatch & Admin" accent="emerald" :items="adminItems" :active-href="activeHref" />
            </template>
        </SidebarContent>

        <SidebarFooter class="border-t border-sidebar-border p-3">
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
