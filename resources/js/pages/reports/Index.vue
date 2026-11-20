<script setup lang="ts">
import BarList from '@/components/reports/BarList.vue';
import TrendChart from '@/components/reports/TrendChart.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { fieldClass, formatMinutes, type Office } from '@/lib/helpdesk';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/vue3';
import { Download, Printer } from 'lucide-vue-next';
import { computed, reactive, watch } from 'vue';

interface Row {
    label: string;
    value: number;
}
interface TechRow {
    id: number;
    name: string;
    assigned: number;
    resolved: number;
    open: number;
    avg_response_minutes: number | null;
    avg_resolution_minutes: number | null;
    sla_percent: number | null;
    backjobs: number;
    backjob_percent: number | null;
}

const props = defineProps<{
    report: {
        summary: {
            total: number;
            resolved: number;
            open: number;
            overdue: number;
            cancelled: number;
            avg_response_minutes: number | null;
            avg_resolution_minutes: number | null;
            sla_percent: number | null;
            on_hold: number;
            backjobs: number;
            backjob_percent: number | null;
        };
        trend: { unit: 'day' | 'month'; points: { key: string; label: string; value: number }[] };
        byCategory: Row[];
        byOffice: Row[];
        byStatus: Row[];
        byPriority: Row[];
        technicians: TechRow[];
    };
    filters: { from: string; to: string; office_code: string; category_id: string | number; technician_id: string | number };
    scope: 'all' | 'mine';
    options: { offices: Office[]; categories: { id: number; name: string }[]; technicians: { id: number; name: string }[] };
}>();

const title = props.scope === 'all' ? 'Reports' : 'My Report';
const breadcrumbs: BreadcrumbItem[] = [{ title, href: '/reports' }];

const filters = reactive({ ...props.filters });

// ---- Date presets ----
const iso = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const presets = computed(() => {
    const today = new Date();
    const daysAgo = (n: number) => new Date(today.getFullYear(), today.getMonth(), today.getDate() - n);
    return [
        { key: 'today', label: 'Today', from: iso(today), to: iso(today) },
        { key: '7', label: 'Last 7 days', from: iso(daysAgo(6)), to: iso(today) },
        { key: '30', label: 'Last 30 days', from: iso(daysAgo(29)), to: iso(today) },
        { key: 'month', label: 'This month', from: iso(new Date(today.getFullYear(), today.getMonth(), 1)), to: iso(today) },
        {
            key: 'lastmonth',
            label: 'Last month',
            from: iso(new Date(today.getFullYear(), today.getMonth() - 1, 1)),
            to: iso(new Date(today.getFullYear(), today.getMonth(), 0)),
        },
        { key: 'year', label: 'This year', from: iso(new Date(today.getFullYear(), 0, 1)), to: iso(today) },
    ];
});
const activePreset = computed(() => presets.value.find((p) => p.from === filters.from && p.to === filters.to)?.key ?? 'custom');
const applyPreset = (key: string) => {
    const p = presets.value.find((x) => x.key === key);
    if (p) {
        filters.from = p.from;
        filters.to = p.to;
    }
};

const query = computed(() => Object.fromEntries(Object.entries(filters).filter(([, v]) => v !== '' && v !== null)));
watch(
    () => ({ ...filters }),
    () => router.get(route('reports.index'), query.value, { preserveState: true, preserveScroll: true, replace: true }),
);
const exportUrl = computed(() => route('reports.export', query.value));
const printReport = () => window.print();

const s = computed(() => props.report.summary);
const tiles = computed(() => [
    { label: 'Tickets filed', value: String(s.value.total), note: `${s.value.cancelled} cancelled` },
    {
        label: 'Resolved',
        value: String(s.value.resolved),
        note: s.value.total ? `${Math.round((s.value.resolved / s.value.total) * 100)}% of filed` : '—',
    },
    { label: 'Still open', value: String(s.value.open), note: `${s.value.overdue} overdue · ${s.value.on_hold} on hold`, warn: s.value.overdue > 0 },
    { label: 'Met target time', value: s.value.sla_percent == null ? '—' : `${s.value.sla_percent}%`, note: 'of resolved tickets' },
    { label: 'Avg. response', value: formatMinutes(s.value.avg_response_minutes), note: 'filed → accepted' },
    { label: 'Avg. resolution', value: formatMinutes(s.value.avg_resolution_minutes), note: 'filed → resolved' },
    {
        label: 'Backjobs',
        value: String(s.value.backjobs),
        note: s.value.backjob_percent == null ? 'repairs that failed again' : `${s.value.backjob_percent}% of resolved · repairs that failed again`,
        warn: s.value.backjobs > 0,
    },
]);

const periodText = computed(() => {
    const f = new Date(filters.from + 'T00:00:00');
    const t = new Date(filters.to + 'T00:00:00');
    const fmt = new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium' });
    return filters.from === filters.to ? fmt.format(f) : `${fmt.format(f)} – ${fmt.format(t)}`;
});
</script>

<template>
    <Head :title="title" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="report flex flex-1 flex-col gap-6 p-4 md:p-6">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 class="page-title">{{ title }}</h1>
                    <p class="page-subtitle">{{ scope === 'all' ? 'All offices and IT personnel' : 'Tickets assigned to you' }} · {{ periodText }}</p>
                </div>
                <div class="no-print flex gap-2">
                    <Button variant="outline" as-child>
                        <a :href="exportUrl"><Download /> Export to Excel (CSV)</a>
                    </Button>
                    <Button variant="outline" @click="printReport"><Printer /> Print</Button>
                </div>
            </div>

            <!-- Filters: one row above the charts -->
            <div class="no-print surface-card flex flex-wrap items-end gap-2 p-3">
                <label class="grid gap-1 text-xs text-muted-foreground">
                    Period
                    <select :value="activePreset" :class="[fieldClass, 'h-9 w-40']" @change="applyPreset(($event.target as HTMLSelectElement).value)">
                        <option v-for="p in presets" :key="p.key" :value="p.key">{{ p.label }}</option>
                        <option value="custom" disabled>Custom range</option>
                    </select>
                </label>
                <label class="grid gap-1 text-xs text-muted-foreground">
                    From
                    <input v-model="filters.from" type="date" :max="filters.to" :class="[fieldClass, 'h-9 w-40']" />
                </label>
                <label class="grid gap-1 text-xs text-muted-foreground">
                    To
                    <input v-model="filters.to" type="date" :min="filters.from" :class="[fieldClass, 'h-9 w-40']" />
                </label>
                <label class="grid min-w-48 flex-1 gap-1 text-xs text-muted-foreground">
                    Office
                    <select v-model="filters.office_code" :class="[fieldClass, 'h-9']">
                        <option value="">All offices</option>
                        <option v-for="o in options.offices" :key="o.code" :value="o.code">{{ o.name }}</option>
                    </select>
                </label>
                <label class="grid gap-1 text-xs text-muted-foreground">
                    Category
                    <select v-model="filters.category_id" :class="[fieldClass, 'h-9 w-48']">
                        <option value="">All categories</option>
                        <option v-for="c in options.categories" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>
                </label>
                <label v-if="scope === 'all'" class="grid gap-1 text-xs text-muted-foreground">
                    Technician
                    <select v-model="filters.technician_id" :class="[fieldClass, 'h-9 w-44']">
                        <option value="">Everyone</option>
                        <option v-for="t in options.technicians" :key="t.id" :value="t.id">{{ t.name }}</option>
                    </select>
                </label>
            </div>

            <!-- KPI row -->
            <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
                <div v-for="t in tiles" :key="t.label" class="surface-card p-4">
                    <div class="text-xs text-muted-foreground">{{ t.label }}</div>
                    <div class="mt-1 text-2xl font-semibold tabular-nums">{{ t.value }}</div>
                    <div :class="['mt-0.5 text-xs', t.warn ? 'font-medium text-red-600 dark:text-red-400' : 'text-muted-foreground']">
                        <span v-if="t.warn" aria-hidden="true">⚠ </span>{{ t.note }}
                    </div>
                </div>
            </div>

            <!-- Trend -->
            <section class="surface-card p-4 md:p-6">
                <h2 class="card-title">Tickets filed per {{ report.trend.unit }}</h2>
                <p class="mb-4 text-xs text-muted-foreground">Hover a column for the exact count.</p>
                <TrendChart v-if="report.summary.total" :points="report.trend.points" :unit="report.trend.unit" />
                <p v-else class="py-10 text-center text-sm text-muted-foreground">No tickets in this period.</p>
            </section>

            <!-- Breakdown -->
            <div class="grid gap-4 lg:grid-cols-2">
                <section class="surface-card p-4 md:p-6">
                    <h2 class="card-title mb-4">By category</h2>
                    <BarList :rows="report.byCategory" />
                </section>
                <section class="surface-card p-4 md:p-6">
                    <h2 class="card-title mb-4">Top offices</h2>
                    <BarList :rows="report.byOffice" />
                </section>
                <section class="surface-card p-4 md:p-6">
                    <h2 class="card-title mb-4">By current status</h2>
                    <BarList :rows="report.byStatus" />
                </section>
                <section class="surface-card p-4 md:p-6">
                    <h2 class="card-title mb-4">By priority</h2>
                    <BarList :rows="report.byPriority" />
                </section>
            </div>

            <!-- Technician performance (admin / dispatcher) -->
            <section v-if="scope === 'all'" class="surface-card overflow-hidden">
                <div class="border-b px-4 py-3">
                    <h2 class="card-title">Technician performance</h2>
                    <p class="text-xs text-muted-foreground">Tickets filed in this period, by assigned technician.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="data-table min-w-[820px]">
                        <thead>
                            <tr>
                                <th>Technician</th>
                                <th class="!text-right">Assigned</th>
                                <th class="!text-right">Resolved</th>
                                <th class="!text-right">Open</th>
                                <th class="!text-right">Avg. response</th>
                                <th class="!text-right">Avg. resolution</th>
                                <th class="w-44">Met target</th>
                                <th class="!text-right" title="Repairs by this technician that failed again (backjob rate = backjobs ÷ resolved)">
                                    Backjobs
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="t in report.technicians" :key="t.id">
                                <td class="font-medium">{{ t.name }}</td>
                                <td class="text-right tabular-nums">{{ t.assigned }}</td>
                                <td class="text-right tabular-nums">{{ t.resolved }}</td>
                                <td class="text-right tabular-nums">{{ t.open }}</td>
                                <td class="text-right tabular-nums">{{ formatMinutes(t.avg_response_minutes) }}</td>
                                <td class="text-right tabular-nums">{{ formatMinutes(t.avg_resolution_minutes) }}</td>
                                <td>
                                    <div v-if="t.sla_percent != null" class="flex items-center gap-2">
                                        <span class="h-2 flex-1 rounded-full bg-muted">
                                            <span
                                                class="block h-full rounded-full bg-[#2a78d6] dark:bg-[#3987e5]"
                                                :style="{ width: `${t.sla_percent}%` }"
                                            />
                                        </span>
                                        <span class="w-10 text-right tabular-nums">{{ t.sla_percent }}%</span>
                                    </div>
                                    <span v-else class="text-muted-foreground">—</span>
                                </td>
                                <td class="text-right tabular-nums">
                                    <span :class="t.backjobs ? 'font-medium text-orange-700 dark:text-orange-400' : 'text-muted-foreground'">{{
                                        t.backjobs
                                    }}</span>
                                    <span v-if="t.backjob_percent != null && t.backjobs" class="text-xs text-muted-foreground">
                                        · {{ t.backjob_percent }}%</span
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-if="!report.technicians.length" class="px-4 py-8 text-center text-sm text-muted-foreground">
                        No assigned tickets in this period.
                    </p>
                </div>
            </section>
        </div>
    </AppLayout>
</template>

<style>
@media print {
    [data-sidebar='sidebar'],
    [data-sidebar='rail'],
    header,
    .no-print {
        display: none !important;
    }
    .report {
        padding: 0 !important;
    }
    .report section,
    .report .rounded-xl {
        break-inside: avoid;
    }
}
</style>
