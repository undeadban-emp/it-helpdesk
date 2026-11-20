<script setup lang="ts">
import PriorityBadge from '@/components/PriorityBadge.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { timeAgo, type LabelValue } from '@/lib/helpdesk';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { AlertTriangle, CheckCircle2, Inbox, PauseCircle, PlusCircle, Wrench } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{
    stats: { open: number; submitted: number; in_progress: number; on_hold: number; overdue: number; resolved_today: number };
    recent: {
        ticket_no: string;
        subject: string;
        office: string;
        category: string | null;
        status: LabelValue;
        priority: LabelValue;
        is_overdue: boolean;
        created_at: string | null;
    }[];
}>();

const page = usePage<SharedData>();
const breadcrumbs: BreadcrumbItem[] = [{ title: 'Dashboard', href: '/dashboard' }];

const cards = computed(() => [
    {
        label: page.props.auth.is_staff ? 'New (unattended)' : 'Waiting for IT',
        value: props.stats.submitted,
        icon: Inbox,
        tone: 'text-sky-600',
        href: '/tickets?status=submitted',
    },
    { label: 'Acknowledged', value: props.stats.in_progress, icon: Wrench, tone: 'text-violet-600', href: '/tickets?status=acknowledged' },
    { label: 'On hold', value: props.stats.on_hold, icon: PauseCircle, tone: 'text-amber-600', href: '/tickets?status=on_hold' },
    { label: 'Overdue', value: props.stats.overdue, icon: AlertTriangle, tone: 'text-red-600', href: '/tickets?status=overdue' },
    { label: 'Resolved today', value: props.stats.resolved_today, icon: CheckCircle2, tone: 'text-emerald-600', href: '/tickets?status=resolved' },
]);
</script>

<template>
    <Head title="Dashboard" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="page-title">Hello, {{ page.props.auth.user.name.split(' ')[0] }}</h1>
                    <p class="page-subtitle">
                        {{
                            page.props.auth.is_staff
                                ? `${stats.open} open ticket(s) across all offices.`
                                : 'Having a computer problem? File a ticket and IT will respond.'
                        }}
                    </p>
                </div>
                <Button as-child>
                    <Link :href="route('tickets.create')"><PlusCircle /> New Ticket</Link>
                </Button>
            </div>

            <div class="grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-5">
                <Link v-for="card in cards" :key="card.label" :href="card.href" class="surface-card p-4 transition-colors hover:bg-accent/50">
                    <div class="flex items-center justify-between text-sm text-muted-foreground">
                        {{ card.label }}
                        <component :is="card.icon" :class="['size-4', card.tone]" />
                    </div>
                    <div class="mt-2 text-3xl font-semibold tabular-nums">{{ card.value }}</div>
                </Link>
            </div>

            <section class="surface-card">
                <div class="flex items-center justify-between border-b px-4 py-3">
                    <h2 class="card-title">Recent tickets</h2>
                    <Link :href="route('tickets.index')" class="text-sm text-primary hover:underline">View all</Link>
                </div>
                <ul v-if="recent.length" class="divide-y">
                    <li v-for="t in recent" :key="t.ticket_no">
                        <Link
                            :href="route('tickets.show', { ticket: t.ticket_no })"
                            class="flex flex-col gap-1 px-4 py-3 hover:bg-accent/50 sm:flex-row sm:items-center sm:gap-4"
                        >
                            <span class="font-mono text-xs text-muted-foreground sm:w-28">{{ t.ticket_no }}</span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-medium">{{ t.subject }}</span>
                                <span class="block truncate text-xs text-muted-foreground">{{ t.office }} · {{ t.category }}</span>
                            </span>
                            <span class="flex items-center gap-3">
                                <PriorityBadge v-bind="t.priority" />
                                <StatusBadge v-bind="t.status" />
                                <span v-if="t.is_overdue" class="text-xs font-medium text-red-600">Overdue</span>
                                <span class="w-20 text-right text-xs text-muted-foreground">{{ timeAgo(t.created_at) }}</span>
                            </span>
                        </Link>
                    </li>
                </ul>
                <div v-else class="px-4 py-12 text-center text-sm text-muted-foreground">No tickets yet.</div>
            </section>
        </div>
    </AppLayout>
</template>
