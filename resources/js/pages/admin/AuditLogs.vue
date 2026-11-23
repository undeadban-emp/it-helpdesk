<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { fieldClass, formatDate, type Paginated } from '@/lib/helpdesk';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/vue3';
import { History } from 'lucide-vue-next';
import { reactive, watch } from 'vue';

interface LogRow {
    id: number;
    at: string | null;
    user: string;
    action: string;
    type: string;
    record_id: string | null;
    label: string | null;
    old: Record<string, unknown> | null;
    new: Record<string, unknown> | null;
    ip: string | null;
}

const props = defineProps<{
    logs: Paginated<LogRow>;
    filters: { user: number | null; action: string; type: string; from: string; to: string };
    users: { value: number; label: string }[];
    actions: string[];
    types: { value: string; label: string }[];
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Audit Log', href: '/admin/audit-logs' }];

const filters = reactive({ ...props.filters, user: props.filters.user ?? '' });
watch(filters, () =>
    router.get(route('admin.audit-logs.index'), Object.fromEntries(Object.entries(filters).filter(([, v]) => v !== '' && v !== null)), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    }),
);

const tone: Record<string, string> = {
    created: 'badge-success',
    updated: 'badge-info',
    deleted: 'badge-danger',
    restored: 'badge-violet',
};

/** Field-level changes, e.g. is_online: 0 → 1. */
const changes = (l: LogRow) => {
    const keys = new Set([...Object.keys(l.old ?? {}), ...Object.keys(l.new ?? {})]);
    return [...keys].map((k) => ({ field: k, from: l.old?.[k], to: l.new?.[k] }));
};
const show = (v: unknown) => (v === null || v === undefined || v === '' ? '—' : String(v));
</script>

<template>
    <Head title="Audit Log" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-6 p-4 lg:p-6">
            <PageHeader title="Audit Log" :icon="History" description="Who changed what, when and from where. Entries can't be edited or deleted." />

            <div class="surface-card overflow-hidden">
                <div class="grid gap-2 p-3.5 sm:grid-cols-2 lg:grid-cols-5">
                    <select v-model="filters.user" :class="[fieldClass, 'h-10']" aria-label="Filter by user">
                        <option value="">Everyone</option>
                        <option v-for="u in users" :key="u.value" :value="u.value">{{ u.label }}</option>
                    </select>
                    <select v-model="filters.action" :class="[fieldClass, 'h-10']" aria-label="Filter by action">
                        <option value="">All actions</option>
                        <option v-for="a in actions" :key="a" :value="a">{{ a }}</option>
                    </select>
                    <select v-model="filters.type" :class="[fieldClass, 'h-10']" aria-label="Filter by record type">
                        <option value="">All records</option>
                        <option v-for="t in types" :key="t.value" :value="t.value">{{ t.label }}</option>
                    </select>
                    <Input v-model="filters.from" type="date" aria-label="From date" />
                    <Input v-model="filters.to" type="date" aria-label="To date" />
                </div>

                <div class="overflow-x-auto border-t">
                    <table class="data-table min-w-[860px]">
                        <thead>
                            <tr>
                                <th scope="col">When</th>
                                <th scope="col">Who</th>
                                <th scope="col">Action</th>
                                <th scope="col">Record</th>
                                <th scope="col">Changes</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="l in logs.data" :key="l.id" class="align-top">
                                <td class="whitespace-nowrap text-muted-foreground">
                                    {{ formatDate(l.at) }}
                                    <div v-if="l.ip" class="font-mono text-[11px]">{{ l.ip }}</div>
                                </td>
                                <td class="font-semibold">{{ l.user }}</td>
                                <td>
                                    <span :class="['badge-soft', tone[l.action] ?? 'badge-neutral']">{{ l.action }}</span>
                                </td>
                                <td>
                                    <div class="font-semibold">{{ l.label ?? '—' }}</div>
                                    <div class="text-[11.5px] text-muted-foreground">
                                        {{ l.type }}<template v-if="l.record_id"> · ID {{ l.record_id }}</template>
                                    </div>
                                </td>
                                <td>
                                    <ul class="space-y-0.5 text-[12px]">
                                        <li v-for="c in changes(l)" :key="c.field">
                                            <span class="font-mono text-muted-foreground">{{ c.field }}</span
                                            >:
                                            <template v-if="l.action === 'updated'">
                                                <span class="text-red-700 line-through dark:text-red-400">{{ show(c.from) }}</span>
                                                →
                                            </template>
                                            <span class="font-semibold">{{ show(l.action === 'deleted' ? c.from : c.to) }}</span>
                                        </li>
                                    </ul>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-if="!logs.data.length" class="border-t px-4 py-12 text-center text-[13px] text-muted-foreground">
                    No audit entries match these filters.
                </div>

                <div v-if="logs.total" class="border-t p-3.5">
                    <Pagination :links="logs.links" :from="logs.from" :to="logs.to" :total="logs.total" />
                </div>
            </div>
        </div>
    </AppLayout>
</template>
