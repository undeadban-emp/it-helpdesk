<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { timeAgo } from '@/lib/helpdesk';
import { getJson, postJson } from '@/lib/http';
import { alertUser, desktopAlertsPermission, enableDesktopAlerts, REALTIME_EVENT, subscribeToAlerts } from '@/lib/realtime';
import type { SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/vue3';
import { Bell, Car, CheckCircle2, Inbox, MessageSquare, RefreshCw, Undo2, UserCheck, X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, type Component } from 'vue';

interface Item {
    id: string;
    kind: string;
    title: string;
    body: string;
    ticket_no: string | null;
    read: boolean;
    at: string | null;
}

const POLL_MS = 5_000;

/** Pages that show live ticket data and should refresh when tickets change. */
const LIVE_PAGES = ['Dashboard', 'tickets/Index', 'tickets/Show', 'tech/Jobs', 'dispatch/TicketBoard', 'reports/Index'];

// Module-level so it survives Inertia page changes (the header re-mounts on every visit).
let lastVersion: string | null = null;
let reloading = false;

function reloadIfChanged(version: string, component: string) {
    const changed = lastVersion !== null && version !== lastVersion;
    lastVersion = version;
    if (!changed || reloading || !LIVE_PAGES.includes(component)) return;

    // Quietly refresh the page data; keeps scroll position and anything being typed.
    reloading = true;
    router.reload({ onFinish: () => (reloading = false) });
}

const page = usePage<SharedData>();
const unread = ref<number>(page.props.notifications_unread ?? 0);
const items = ref<Item[]>([]);
const loaded = ref(false);
const toasts = ref<Item[]>([]);

const icons: Record<string, Component> = {
    new: Inbox,
    assigned: UserCheck,
    status: RefreshCw,
    comment: MessageSquare,
    trip: Car,
    released: Undo2,
    resolved: CheckCircle2,
};

// Remember what we've already shown across Inertia page changes (component re-mounts).
const SEEN_KEY = 'helpdesk.seenNotifications';
function seenIds(): Set<string> {
    try {
        return new Set(JSON.parse(sessionStorage.getItem(SEEN_KEY) ?? '[]'));
    } catch {
        return new Set();
    }
}
function rememberSeen(ids: string[]) {
    try {
        sessionStorage.setItem(SEEN_KEY, JSON.stringify(ids.slice(0, 50)));
    } catch {
        /* storage blocked — toasts may repeat, harmless */
    }
}

async function refresh(force = false) {
    if (!force && document.visibilityState === 'hidden') return; // resumes when the tab is shown again
    try {
        const data = await getJson<{ version: string; unread: number; items: Item[] }>(route('notifications.feed'));
        reloadIfChanged(data.version, page.component);
        const seen = seenIds();
        const firstEverLoad = seen.size === 0 && !sessionStorage.getItem(SEEN_KEY);

        // Pop up anything new and unread (but not the backlog on the very first load).
        if (!firstEverLoad) {
            const fresh = data.items.filter((i) => !i.read && !seen.has(i.id));
            fresh.slice(0, 3).forEach(showToast);
            // Chime + desktop pop-up (once per alert, also when it already came over the WebSocket).
            fresh.slice(0, 3).forEach((i) => alertUser({ id: i.id, title: i.title, body: i.body, ticket_no: i.ticket_no }));
        }

        rememberSeen(data.items.map((i) => i.id));
        items.value = data.items;
        unread.value = data.unread;
        loaded.value = true;
        updateTitle();
    } catch {
        /* offline / session expired — try again next tick */
    }
}

function showToast(item: Item) {
    toasts.value = [item, ...toasts.value.filter((t) => t.id !== item.id)].slice(0, 3);
    setTimeout(() => dismiss(item.id), 8_000);
}
const dismiss = (id: string) => (toasts.value = toasts.value.filter((t) => t.id !== id));
const openItem = (item: Item) => {
    dismiss(item.id);
    router.visit(route('notifications.open', { id: item.id }));
};

async function markAllRead() {
    await postJson(route('notifications.read-all'));
    items.value = items.value.map((i) => ({ ...i, read: true }));
    unread.value = 0;
    updateTitle();
}

function updateTitle() {
    const base = document.title.replace(/^\(\d+\+?\)\s*/, '');
    document.title = unread.value > 0 ? `(${unread.value > 99 ? '99+' : unread.value}) ${base}` : base;
}

const badge = computed(() => (unread.value > 99 ? '99+' : String(unread.value)));

let timer: ReturnType<typeof setInterval> | undefined;
const onVisible = () => document.visibilityState === 'visible' && refresh();
// An alert arrived over the WebSocket: refresh the bell right away (the chime already played).
const onRealtime = () => refresh(true);

// Desktop pop-ups need the user's permission once (asked from a click).
const desktopPermission = ref(desktopAlertsPermission());
async function askDesktopAlerts() {
    desktopPermission.value = await enableDesktopAlerts();
}

onMounted(() => {
    subscribeToAlerts(page.props.auth.user?.id);
    refresh();
    timer = setInterval(refresh, POLL_MS);
    document.addEventListener('visibilitychange', onVisible);
    window.addEventListener(REALTIME_EVENT, onRealtime);
});
onBeforeUnmount(() => {
    clearInterval(timer);
    document.removeEventListener('visibilitychange', onVisible);
    window.removeEventListener(REALTIME_EVENT, onRealtime);
});
</script>

<template>
    <DropdownMenu @update:open="(open: boolean) => open && refresh()">
        <DropdownMenuTrigger as-child>
            <Button variant="ghost" size="icon" class="relative" :aria-label="unread ? `Notifications, ${unread} unread` : 'Notifications'">
                <Bell class="size-5" />
                <span
                    v-if="unread > 0"
                    class="absolute -right-0.5 -top-0.5 flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-semibold text-white"
                >
                    {{ badge }}
                </span>
            </Button>
        </DropdownMenuTrigger>

        <DropdownMenuContent align="end" class="w-[min(24rem,calc(100vw-2rem))] p-0">
            <div class="flex items-center justify-between border-b px-4 py-2.5">
                <span class="font-medium">Notifications</span>
                <button v-if="unread > 0" type="button" class="text-xs text-primary hover:underline" @click="markAllRead">Mark all as read</button>
            </div>

            <ul v-if="items.length" class="max-h-[70vh] divide-y overflow-y-auto">
                <li v-for="n in items" :key="n.id">
                    <Link
                        :href="route('notifications.open', { id: n.id })"
                        :class="['flex gap-3 px-4 py-3 text-sm hover:bg-accent', n.read ? '' : 'bg-primary/5']"
                    >
                        <component
                            :is="icons[n.kind] ?? Bell"
                            :class="['mt-0.5 size-4 shrink-0', n.read ? 'text-muted-foreground' : 'text-primary']"
                        />
                        <span class="min-w-0 flex-1">
                            <span :class="['block', n.read ? '' : 'font-semibold']">{{ n.title }}</span>
                            <span class="line-clamp-2 block text-xs text-muted-foreground">{{ n.body }}</span>
                            <span class="mt-0.5 block text-[11px] text-muted-foreground">{{ timeAgo(n.at) }}</span>
                        </span>
                        <span v-if="!n.read" class="mt-1.5 size-2 shrink-0 rounded-full bg-primary" aria-label="Unread" />
                    </Link>
                </li>
            </ul>
            <p v-else class="px-4 py-10 text-center text-sm text-muted-foreground">{{ loaded ? 'No notifications yet.' : 'Loading…' }}</p>
            <!-- Desktop pop-ups with sound when the helpdesk tab is in the background -->
            <div v-if="desktopPermission === 'default'" class="border-t px-4 py-2.5">
                <button type="button" class="text-xs font-semibold text-primary hover:underline" @click="askDesktopAlerts">
                    Turn on desktop alerts (pop-up + sound)
                </button>
            </div>
            <p v-else-if="desktopPermission === 'denied'" class="border-t px-4 py-2.5 text-[11.5px] text-muted-foreground">
                Desktop alerts are blocked in this browser. Allow notifications for this site to get pop-ups.
            </p>
        </DropdownMenuContent>
    </DropdownMenu>

    <!-- Pop-up toasts for newly arrived notifications -->
    <Teleport to="body">
        <div class="pointer-events-none fixed bottom-4 right-4 z-[60] flex w-[min(22rem,calc(100vw-2rem))] flex-col gap-2" aria-live="polite">
            <TransitionGroup
                enter-from-class="translate-y-2 opacity-0"
                leave-to-class="opacity-0"
                enter-active-class="transition"
                leave-active-class="transition"
            >
                <div
                    v-for="t in toasts"
                    :key="t.id"
                    class="pointer-events-auto flex cursor-pointer gap-3 rounded-lg border bg-background p-3 text-sm shadow-lg hover:bg-accent"
                    role="status"
                    @click="openItem(t)"
                >
                    <component :is="icons[t.kind] ?? Bell" class="mt-0.5 size-4 shrink-0 text-primary" />
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold">{{ t.title }}</span>
                        <span class="line-clamp-2 block text-xs text-muted-foreground">{{ t.body }}</span>
                    </span>
                    <button
                        type="button"
                        class="self-start text-muted-foreground hover:text-foreground"
                        aria-label="Dismiss"
                        @click.stop="dismiss(t.id)"
                    >
                        <X class="size-4" />
                    </button>
                </div>
            </TransitionGroup>
        </div>
    </Teleport>
</template>
