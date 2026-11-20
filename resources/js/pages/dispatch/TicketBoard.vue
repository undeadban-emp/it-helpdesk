<script setup lang="ts">
import PriorityBadge from '@/components/PriorityBadge.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { getInitials } from '@/composables/useInitials';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDate, type LabelValue } from '@/lib/helpdesk';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Building2, CheckCircle2, Clock, ExternalLink, Hand, Inbox, LoaderCircle, PauseCircle, Phone, UserCheck, Wrench } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

type ColumnKey = 'unassigned' | 'acknowledged' | 'on_hold' | 'resolved_today';

interface Card {
    ticket_no: string;
    subject: string;
    description: string;
    asset_tag: string | null;
    contact_phone: string | null;
    due_at: string | null;
    findings: string | null;
    solution: string | null;
    office: string;
    category: string | null;
    priority: LabelValue;
    status: LabelValue;
    requester: string | null;
    is_overdue: boolean;
    is_backjob: boolean;
    created_at: string | null;
    status_since: string | null;
    hold_reason: string | null;
    taken: { id: number; by: string; at: string | null; how: 'accepted' | 'assigned' } | null;
    resolved_at: string | null;
    total_minutes: number | null;
}

interface Workload {
    id: number;
    name: string;
    role: string;
    acknowledged: number;
    on_hold: number;
    resolved_today: number;
    limit: number;
}

const props = defineProps<{
    columns: Record<ColumnKey, Card[]>;
    counts: Record<ColumnKey, number>;
    tech: number | null;
    technicians: Workload[];
    perColumn: number;
}>();

const page = usePage<SharedData>();
const breadcrumbs: BreadcrumbItem[] = [{ title: 'Ticket Board', href: '/dispatch/board' }];

const columnMeta: { key: ColumnKey; title: string; icon: typeof Inbox; dot: string; empty: string }[] = [
    { key: 'unassigned', title: 'Not yet taken', icon: Inbox, dot: 'bg-sky-500', empty: 'Every ticket has been taken.' },
    { key: 'acknowledged', title: 'Acknowledged', icon: Wrench, dot: 'bg-violet-500', empty: 'Nobody is working on a ticket.' },
    { key: 'on_hold', title: 'On hold', icon: PauseCircle, dot: 'bg-amber-500', empty: 'Nothing is waiting for parts.' },
    { key: 'resolved_today', title: 'Resolved today', icon: CheckCircle2, dot: 'bg-emerald-500', empty: 'Nothing resolved yet today.' },
];

const priorityStripe: Record<string, string> = {
    critical: 'before:bg-red-500',
    high: 'before:bg-amber-500',
    normal: 'before:bg-sky-500',
    low: 'before:bg-zinc-300 dark:before:bg-zinc-600',
};

// Stable colour per person for the avatar circles.
const avatarTones = [
    'bg-violet-100 text-violet-800 dark:bg-violet-950 dark:text-violet-300',
    'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-300',
    'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300',
    'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300',
    'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300',
    'bg-teal-100 text-teal-800 dark:bg-teal-950 dark:text-teal-300',
];
const avatarTone = (id: number) => avatarTones[id % avatarTones.length];

// ---- Time in status ------------------------------------------------------------
const now = ref(Date.now());
const minutesSince = (iso: string | null) => (iso ? Math.max(0, Math.floor((now.value - new Date(iso).getTime()) / 60000)) : null);

function shortDuration(min: number | null): string {
    if (min === null) return '—';
    if (min < 1) return 'now';
    if (min < 60) return `${min}m`;
    if (min < 1440) {
        const h = Math.floor(min / 60);
        const m = min % 60;
        return m ? `${h}h ${m}m` : `${h}h`;
    }
    const d = Math.floor(min / 1440);
    const h = Math.floor((min % 1440) / 60);
    return h ? `${d}d ${h}h` : `${d}d`;
}

const columnOf = (c: Card): ColumnKey =>
    c.status.value === 'resolved' ? 'resolved_today' : c.status.value === 'on_hold' ? 'on_hold' : c.taken ? 'acknowledged' : 'unassigned';

/** Grey → amber → red when a ticket has sat too long in its status. */
function timeTone(c: Card): string {
    const column = columnOf(c);
    const min = minutesSince(c.status_since) ?? 0;
    const [warn, late] =
        column === 'unassigned' ? [15, 60] : column === 'acknowledged' ? [240, 480] : column === 'on_hold' ? [1440, 4320] : [Infinity, Infinity];
    if (min >= late || (column === 'acknowledged' && c.is_overdue)) return 'text-red-600 dark:text-red-400';
    if (min >= warn) return 'text-amber-600 dark:text-amber-400';
    return 'text-muted-foreground';
}

const statusSinceLabel = (c: Card): string =>
    ({
        unassigned: 'Waiting to be taken for',
        acknowledged: 'Acknowledged for',
        on_hold: 'On hold for',
        resolved_today: 'Fixed in',
    })[columnOf(c)];

// ---- Filter by technician --------------------------------------------------------
const setTech = (id: number | null) =>
    router.get(route('dispatch.board'), { tech: id || undefined }, { preserveScroll: true, preserveState: true, replace: true });
const selectedTech = computed(() => props.technicians.find((t) => t.id === props.tech) ?? null);
const staffByLoad = computed(() =>
    [...props.technicians].sort((a, b) => b.acknowledged + b.on_hold - (a.acknowledged + a.on_hold) || a.name.localeCompare(b.name)),
);
const loadPercent = (w: Workload) => Math.min(100, Math.round((w.acknowledged / Math.max(1, w.limit)) * 100));
const loadLabel = (w: Workload) => (w.acknowledged + w.on_hold === 0 ? 'Free' : `${w.acknowledged}/${w.limit} active`);

// ---- Detail panel -----------------------------------------------------------------
// Keep the ticket number, not the object, so the panel updates after each refresh.
const openNo = ref<string | null>(null);
const selected = computed<Card | null>(() => {
    if (!openNo.value) return null;
    for (const col of Object.values(props.columns)) {
        const found = col.find((c) => c.ticket_no === openNo.value);
        if (found) return found;
    }
    return null;
});
const panelOpen = computed({
    get: () => selected.value !== null,
    set: (v: boolean) => {
        if (!v) openNo.value = null;
    },
});

// ---- Assign ------------------------------------------------------------------------
const assigning = ref<number | null>(null);
function assign(c: Card, technicianId: number) {
    assigning.value = technicianId;
    router.post(
        route('tickets.assign', { ticket: c.ticket_no }),
        { technician_id: technicianId },
        { preserveScroll: true, onFinish: () => (assigning.value = null) },
    );
}
const canAssign = (c: Card) => ['submitted', 'acknowledged', 'on_hold'].includes(c.status.value);

// ---- Auto refresh -------------------------------------------------------------------
const lastRefresh = ref(new Date());
let poll: ReturnType<typeof setInterval> | undefined;
let tick: ReturnType<typeof setInterval> | undefined;
onMounted(() => {
    tick = setInterval(() => (now.value = Date.now()), 30_000);
    poll = setInterval(() => {
        if (document.hidden || assigning.value) return;
        router.reload({ only: ['columns', 'counts', 'technicians'], onSuccess: () => (lastRefresh.value = new Date()) });
    }, 30_000);
});
onBeforeUnmount(() => {
    clearInterval(poll);
    clearInterval(tick);
});
</script>

<template>
    <Head title="Ticket Board" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-6 p-4 lg:p-6">
            <!-- Header -->
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 class="page-title">Ticket Board</h1>
                    <p class="page-subtitle">Click a ticket to see its details.</p>
                </div>
                <p class="flex items-center gap-1.5 text-xs text-muted-foreground">
                    <span class="relative flex size-2">
                        <span class="absolute inline-flex size-full animate-ping rounded-full bg-emerald-400 opacity-75" />
                        <span class="relative inline-flex size-2 rounded-full bg-emerald-500" />
                    </span>
                    Live · updated {{ lastRefresh.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }) }}
                </p>
            </div>

            <!-- IT staff strip -->
            <section>
                <div class="mb-2 flex items-center justify-between">
                    <h2 class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">Technicians</h2>
                    <button v-if="tech" type="button" class="text-xs font-medium text-primary hover:underline" @click="setTech(null)">
                        Show everyone
                    </button>
                </div>
                <div class="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1">
                    <button
                        v-for="w in staffByLoad"
                        :key="w.id"
                        type="button"
                        :class="[
                            'surface-card flex w-48 shrink-0 items-center gap-3 px-3 py-2.5 text-left transition hover:shadow-sm',
                            tech === w.id ? 'border-primary ring-2 ring-primary/30' : tech ? 'opacity-60 hover:opacity-100' : '',
                        ]"
                        :title="`Show only ${w.name}'s tickets`"
                        @click="setTech(tech === w.id ? null : w.id)"
                    >
                        <span :class="['flex size-9 shrink-0 items-center justify-center rounded-full text-xs font-semibold', avatarTone(w.id)]">
                            {{ getInitials(w.name) }}
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-medium">{{ w.name }}</span>
                            <span class="mt-1 block h-1.5 overflow-hidden rounded-full bg-muted">
                                <span
                                    :class="[
                                        'block h-full rounded-full',
                                        w.acknowledged >= w.limit ? 'bg-red-500' : w.acknowledged ? 'bg-violet-500' : 'bg-emerald-500',
                                    ]"
                                    :style="{ width: `${w.acknowledged ? loadPercent(w) : 100}%` }"
                                />
                            </span>
                            <span class="mt-1 block text-[11px] text-muted-foreground">
                                {{ loadLabel(w) }}<template v-if="w.on_hold"> · {{ w.on_hold }} on hold</template>
                            </span>
                        </span>
                    </button>
                </div>
            </section>

            <p v-if="selectedTech" class="-mt-2 text-sm text-muted-foreground">
                Showing <strong class="text-foreground">{{ selectedTech.name }}</strong
                >'s tickets. "Not yet taken" still shows every untaken ticket.
            </p>

            <!-- Kanban -->
            <div class="grid flex-1 gap-4 md:grid-cols-2 xl:grid-cols-4">
                <section v-for="col in columnMeta" :key="col.key" class="flex min-h-0 flex-col rounded-2xl bg-muted/50 p-2 dark:bg-muted/30">
                    <header class="flex items-center justify-between px-2 pb-2.5 pt-1.5">
                        <h2 class="flex items-center gap-2 text-sm font-semibold">
                            <span :class="['size-2 rounded-full', col.dot]" />
                            {{ col.title }}
                        </h2>
                        <span class="text-xs font-semibold tabular-nums text-muted-foreground">{{ counts[col.key] }}</span>
                    </header>

                    <div class="flex flex-col gap-2 xl:max-h-[calc(100vh-18rem)] xl:overflow-y-auto">
                        <button
                            v-for="c in columns[col.key]"
                            :key="c.ticket_no"
                            type="button"
                            :class="[
                                'relative overflow-hidden rounded-lg border bg-card py-2.5 pl-4 pr-3 text-left shadow-xs transition hover:border-primary/40 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
                                'before:absolute before:inset-y-0 before:left-0 before:w-1',
                                priorityStripe[c.priority.value] ?? priorityStripe.normal,
                                openNo === c.ticket_no ? 'border-primary ring-1 ring-primary' : '',
                            ]"
                            @click="openNo = c.ticket_no"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-mono text-[11px] text-muted-foreground">{{ c.ticket_no }}</span>
                                <span class="flex gap-1">
                                    <span v-if="c.is_backjob" class="size-1.5 rounded-full bg-orange-500" title="Backjob" />
                                    <span v-if="c.is_overdue && col.key !== 'resolved_today'" class="text-[10px] font-semibold uppercase text-red-600"
                                        >Overdue</span
                                    >
                                </span>
                            </div>
                            <p class="mt-0.5 line-clamp-2 text-sm font-medium leading-snug">{{ c.subject }}</p>
                            <p class="mt-1 truncate text-xs text-muted-foreground">{{ c.office }}</p>

                            <div class="mt-2.5 flex items-center justify-between gap-2">
                                <span v-if="c.taken" class="flex min-w-0 items-center gap-1.5">
                                    <span
                                        :class="[
                                            'flex size-6 shrink-0 items-center justify-center rounded-full text-[10px] font-semibold',
                                            avatarTone(c.taken.id),
                                        ]"
                                    >
                                        {{ getInitials(c.taken.by) }}
                                    </span>
                                    <span class="truncate text-xs">{{ c.taken.by }}</span>
                                </span>
                                <span v-else class="text-xs font-medium text-sky-700 dark:text-sky-400">Needs a technician</span>

                                <span :class="['flex shrink-0 items-center gap-1 text-[11px] font-medium tabular-nums', timeTone(c)]">
                                    <template v-if="col.key === 'resolved_today'"
                                        ><CheckCircle2 class="size-3 text-emerald-600" /> {{ shortDuration(c.total_minutes) }}</template
                                    >
                                    <template v-else><Clock class="size-3" /> {{ shortDuration(minutesSince(c.status_since)) }}</template>
                                </span>
                            </div>
                        </button>

                        <div
                            v-if="!columns[col.key].length"
                            class="flex flex-col items-center gap-2 rounded-lg border border-dashed px-4 py-10 text-center text-xs text-muted-foreground"
                        >
                            <component :is="col.icon" class="size-5 opacity-50" />
                            {{ col.empty }}
                        </div>
                        <p v-else-if="counts[col.key] > columns[col.key].length" class="py-1 text-center text-xs text-muted-foreground">
                            Showing {{ columns[col.key].length }} of {{ counts[col.key] }} ·
                            <Link
                                :href="
                                    route('tickets.index', {
                                        status: col.key === 'resolved_today' ? 'resolved' : col.key === 'unassigned' ? 'submitted' : col.key,
                                    })
                                "
                                class="text-primary hover:underline"
                                >see all</Link
                            >
                        </p>
                    </div>
                </section>
            </div>
        </div>

        <!-- Detail panel -->
        <Sheet v-model:open="panelOpen">
            <SheetContent side="right" class="flex w-full flex-col gap-0 overflow-y-auto p-0 sm:max-w-md">
                <template v-if="selected">
                    <SheetHeader class="space-y-2 border-b p-5 pr-12 text-left">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-xs text-muted-foreground">{{ selected.ticket_no }}</span>
                            <StatusBadge v-bind="selected.status" />
                            <span
                                v-if="selected.is_backjob"
                                class="rounded bg-orange-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-orange-800 dark:bg-orange-950 dark:text-orange-300"
                                >Backjob</span
                            >
                            <span
                                v-if="selected.is_overdue && selected.status.value !== 'resolved'"
                                class="rounded bg-red-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-red-700 dark:bg-red-950 dark:text-red-300"
                                >Overdue</span
                            >
                        </div>
                        <SheetTitle class="text-lg leading-snug">{{ selected.subject }}</SheetTitle>
                        <SheetDescription class="flex items-center gap-1.5">
                            <Building2 class="size-3.5 shrink-0" /> {{ selected.office }}
                        </SheetDescription>
                    </SheetHeader>

                    <div class="flex-1 space-y-5 p-5">
                        <!-- Time in status -->
                        <div class="flex items-center gap-3 rounded-xl bg-muted/60 px-4 py-3">
                            <Clock :class="['size-5', timeTone(selected)]" />
                            <div>
                                <p class="text-xs text-muted-foreground">{{ statusSinceLabel(selected) }}</p>
                                <p :class="['text-lg font-semibold tabular-nums', timeTone(selected)]">
                                    {{
                                        shortDuration(
                                            selected.status.value === 'resolved' ? selected.total_minutes : minutesSince(selected.status_since),
                                        )
                                    }}
                                </p>
                            </div>
                        </div>

                        <!-- On hold reason -->
                        <div
                            v-if="selected.hold_reason"
                            class="rounded-xl border border-amber-200 bg-amber-50 p-3.5 dark:border-amber-900 dark:bg-amber-950/40"
                        >
                            <p class="flex items-center gap-1.5 text-xs font-semibold text-amber-800 dark:text-amber-300">
                                <PauseCircle class="size-3.5" /> Why it's on hold
                            </p>
                            <p class="mt-1 whitespace-pre-line text-sm">{{ selected.hold_reason }}</p>
                        </div>

                        <!-- Resolution -->
                        <div
                            v-if="selected.findings || selected.solution"
                            class="space-y-2 rounded-xl border border-emerald-200 bg-emerald-50 p-3.5 dark:border-emerald-900 dark:bg-emerald-950/40"
                        >
                            <div v-if="selected.findings">
                                <p class="text-xs font-semibold text-emerald-800 dark:text-emerald-300">Issue found</p>
                                <p class="whitespace-pre-line text-sm">{{ selected.findings }}</p>
                            </div>
                            <div v-if="selected.solution">
                                <p class="text-xs font-semibold text-emerald-800 dark:text-emerald-300">Solution</p>
                                <p class="whitespace-pre-line text-sm">{{ selected.solution }}</p>
                            </div>
                        </div>

                        <!-- Problem -->
                        <div>
                            <h3 class="mb-1 text-xs font-semibold uppercase tracking-wider text-muted-foreground">Reported problem</h3>
                            <p class="whitespace-pre-line text-sm">{{ selected.description || '—' }}</p>
                        </div>

                        <!-- Details -->
                        <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
                            <div>
                                <dt class="text-xs text-muted-foreground">Priority</dt>
                                <dd><PriorityBadge v-bind="selected.priority" /></dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">Category</dt>
                                <dd>{{ selected.category ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">Requested by</dt>
                                <dd>{{ selected.requester ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">Contact</dt>
                                <dd>
                                    <a
                                        v-if="selected.contact_phone"
                                        :href="`tel:${selected.contact_phone}`"
                                        class="inline-flex items-center gap-1 text-primary hover:underline"
                                    >
                                        <Phone class="size-3.5" /> {{ selected.contact_phone }}
                                    </a>
                                    <span v-else>—</span>
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">Asset tag</dt>
                                <dd class="font-mono text-xs leading-5">{{ selected.asset_tag ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">Filed</dt>
                                <dd>{{ formatDate(selected.created_at) }}</dd>
                            </div>
                            <div v-if="selected.status.value !== 'resolved'">
                                <dt class="text-xs text-muted-foreground">Due</dt>
                                <dd :class="selected.is_overdue ? 'font-medium text-red-600' : ''">{{ formatDate(selected.due_at) }}</dd>
                            </div>
                            <div v-else>
                                <dt class="text-xs text-muted-foreground">Resolved</dt>
                                <dd>{{ formatDate(selected.resolved_at) }}</dd>
                            </div>
                        </dl>

                        <!-- Taken by -->
                        <div>
                            <h3 class="mb-2 text-xs font-semibold uppercase tracking-wider text-muted-foreground">Technician</h3>
                            <div v-if="selected.taken" class="flex items-center gap-3 rounded-xl border p-3">
                                <span
                                    :class="[
                                        'flex size-10 shrink-0 items-center justify-center rounded-full text-sm font-semibold',
                                        avatarTone(selected.taken.id),
                                    ]"
                                >
                                    {{ getInitials(selected.taken.by) }}
                                </span>
                                <div class="min-w-0">
                                    <p class="font-medium">{{ selected.taken.by }}</p>
                                    <p class="flex items-center gap-1 text-xs text-muted-foreground">
                                        <Hand v-if="selected.taken.how === 'accepted'" class="size-3" />
                                        <UserCheck v-else class="size-3" />
                                        {{ selected.taken.how === 'accepted' ? 'Accepted it' : 'Assigned by dispatch' }} ·
                                        {{ formatDate(selected.taken.at) }}
                                    </p>
                                </div>
                            </div>
                            <p v-else class="rounded-xl border border-dashed p-3 text-sm text-muted-foreground">Nobody has taken this ticket yet.</p>
                        </div>

                        <!-- Assign / reassign -->
                        <div v-if="canAssign(selected)">
                            <h3 class="mb-2 text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                                {{ selected.taken ? 'Reassign to' : 'Assign to' }}
                            </h3>
                            <p v-if="page.props.errors?.technician_id" class="mb-2 text-sm text-red-600">{{ page.props.errors.technician_id }}</p>
                            <ul class="divide-y rounded-xl border">
                                <li
                                    v-for="w in technicians.filter((t) => t.id !== selected!.taken?.id)"
                                    :key="w.id"
                                    class="flex items-center gap-3 px-3 py-2"
                                >
                                    <span
                                        :class="[
                                            'flex size-8 shrink-0 items-center justify-center rounded-full text-xs font-semibold',
                                            avatarTone(w.id),
                                        ]"
                                    >
                                        {{ getInitials(w.name) }}
                                    </span>
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-sm font-medium">{{ w.name }}</p>
                                        <p :class="['text-xs', w.acknowledged >= w.limit ? 'text-red-600' : 'text-muted-foreground']">
                                            {{ loadLabel(w) }}<template v-if="w.on_hold"> · {{ w.on_hold }} on hold</template>
                                        </p>
                                    </div>
                                    <Button
                                        size="sm"
                                        :variant="selected.taken ? 'outline' : 'default'"
                                        :disabled="assigning !== null"
                                        @click="assign(selected, w.id)"
                                    >
                                        <LoaderCircle v-if="assigning === w.id" class="animate-spin" />
                                        {{ selected.taken ? 'Reassign' : 'Assign' }}
                                    </Button>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <div class="sticky bottom-0 border-t bg-background p-4">
                        <Button as-child class="w-full">
                            <Link :href="route('tickets.show', { ticket: selected.ticket_no })"><ExternalLink /> Open full ticket</Link>
                        </Button>
                    </div>
                </template>
            </SheetContent>
        </Sheet>
    </AppLayout>
</template>
