<script setup lang="ts">
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatRange, type Option } from '@/lib/helpdesk';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight, List } from 'lucide-vue-next';
import { computed } from 'vue';

interface CalEvent {
    request_no: string;
    title: string;
    venue: string;
    office: string;
    starts_at: string;
    ends_at: string;
    status: Option;
    personnel: string[];
    mine: boolean;
}

const props = defineProps<{ month: string; grid_start: string; grid_end: string; events: CalEvent[] }>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Personnel Requests', href: '/personnel-requests' },
    { title: 'Event Calendar', href: '/personnel-requests/calendar' },
];

const monthDate = computed(() => {
    const [y, m] = props.month.split('-').map(Number);
    return new Date(y, m - 1, 1);
});
const monthLabel = computed(() => new Intl.DateTimeFormat('en-PH', { month: 'long', year: 'numeric' }).format(monthDate.value));

const ymd = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const shift = (n: number) => {
    const d = new Date(monthDate.value);
    d.setMonth(d.getMonth() + n);
    router.get(route('personnel-requests.calendar'), { month: ymd(d).slice(0, 7) }, { preserveScroll: true });
};

// Build the 6×7 grid; each day lists the events that touch it.
const days = computed(() => {
    const [y, m, d] = props.grid_start.split('-').map(Number);
    const start = new Date(y, m - 1, d);
    const end = new Date(props.grid_end + 'T23:59:59');
    const out: { date: Date; key: string; inMonth: boolean; isToday: boolean; events: CalEvent[] }[] = [];
    const today = ymd(new Date());
    for (const cur = new Date(start); cur <= end; cur.setDate(cur.getDate() + 1)) {
        const dayStart = new Date(cur);
        const dayEnd = new Date(cur);
        dayEnd.setHours(23, 59, 59, 999);
        out.push({
            date: new Date(cur),
            key: ymd(cur),
            inMonth: cur.getMonth() === monthDate.value.getMonth(),
            isToday: ymd(cur) === today,
            events: props.events.filter((e) => new Date(e.starts_at) <= dayEnd && new Date(e.ends_at) >= dayStart),
        });
    }
    return out;
});

const tone: Record<string, string> = {
    pending: 'border-l-amber-500 bg-amber-50 dark:bg-amber-950/40',
    approved: 'border-l-sky-500 bg-sky-50 dark:bg-sky-950/40',
    assigned: 'border-l-violet-500 bg-violet-50 dark:bg-violet-950/40',
    completed: 'border-l-emerald-500 bg-emerald-50 dark:bg-emerald-950/40',
};
const time = (iso: string) => new Intl.DateTimeFormat('en-PH', { hour: 'numeric', minute: '2-digit' }).format(new Date(iso));
const upcoming = computed(() => props.events.filter((e) => new Date(e.ends_at) >= new Date()));
</script>

<template>
    <Head title="Event Calendar" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-6 p-4 lg:p-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="page-title">Event Calendar</h1>
                    <p class="page-subtitle">Events IT personnel are requested for. Your own assignments are outlined.</p>
                </div>
                <div class="flex items-center gap-2">
                    <Button variant="outline" size="icon" aria-label="Previous month" @click="shift(-1)"><ChevronLeft /></Button>
                    <span class="min-w-40 text-center font-medium">{{ monthLabel }}</span>
                    <Button variant="outline" size="icon" aria-label="Next month" @click="shift(1)"><ChevronRight /></Button>
                    <Button variant="ghost" as-child
                        ><Link :href="route('personnel-requests.index')"><List /> List</Link></Button
                    >
                </div>
            </div>

            <div class="flex flex-wrap gap-3 text-xs text-muted-foreground">
                <span class="flex items-center gap-1"><span class="size-2.5 rounded-full bg-amber-500" /> Pending approval</span>
                <span class="flex items-center gap-1"><span class="size-2.5 rounded-full bg-sky-500" /> Approved</span>
                <span class="flex items-center gap-1"><span class="size-2.5 rounded-full bg-violet-500" /> Personnel assigned</span>
                <span class="flex items-center gap-1"><span class="size-2.5 rounded-full bg-emerald-500" /> Completed</span>
            </div>

            <!-- Month grid (tablet and up) -->
            <div class="surface-card hidden overflow-hidden md:block">
                <div class="grid grid-cols-7 border-b bg-muted/40 text-center text-xs font-medium uppercase text-muted-foreground">
                    <div v-for="d in ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']" :key="d" class="py-2">{{ d }}</div>
                </div>
                <div class="grid grid-cols-7">
                    <div
                        v-for="day in days"
                        :key="day.key"
                        :class="[
                            'min-h-28 border-b border-r p-1.5 [&:nth-child(7n)]:border-r-0',
                            day.inMonth ? '' : 'bg-muted/30 text-muted-foreground',
                        ]"
                    >
                        <div :class="['mb-1 text-right text-xs', day.isToday ? 'font-bold text-primary' : '']">{{ day.date.getDate() }}</div>
                        <Link
                            v-for="e in day.events"
                            :key="e.request_no"
                            :href="route('personnel-requests.show', { personnelRequest: e.request_no })"
                            :class="[
                                'mb-1 block truncate rounded border-l-4 px-1.5 py-0.5 text-xs hover:opacity-80',
                                tone[e.status.value] ?? '',
                                e.mine ? 'ring-1 ring-primary' : '',
                            ]"
                            :title="`${e.title} · ${formatRange(e.starts_at, e.ends_at)} · ${e.venue}`"
                        >
                            {{ time(e.starts_at) }} {{ e.title }}
                        </Link>
                    </div>
                </div>
            </div>

            <!-- Phone: agenda list -->
            <div class="space-y-2 md:hidden">
                <p v-if="!upcoming.length" class="rounded-xl border px-4 py-10 text-center text-sm text-muted-foreground">
                    No upcoming events this month.
                </p>
                <Link
                    v-for="e in upcoming"
                    :key="e.request_no"
                    :href="route('personnel-requests.show', { personnelRequest: e.request_no })"
                    :class="['block rounded-xl border border-l-4 p-3', tone[e.status.value] ?? '']"
                >
                    <div class="font-medium">{{ e.title }}</div>
                    <div class="text-xs text-muted-foreground">{{ formatRange(e.starts_at, e.ends_at) }} · {{ e.venue }}</div>
                    <div v-if="e.personnel.length" class="mt-1 text-xs">{{ e.personnel.join(', ') }}</div>
                </Link>
            </div>
        </div>
    </AppLayout>
</template>
