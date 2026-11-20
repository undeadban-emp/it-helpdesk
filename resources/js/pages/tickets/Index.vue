<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import PriorityBadge from '@/components/PriorityBadge.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { fieldClass, timeAgo, type Option, type Paginated, type TicketListItem } from '@/lib/helpdesk';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Inbox, PlusCircle, Search } from 'lucide-vue-next';
import { reactive, watch } from 'vue';

const props = defineProps<{
    tickets: Paginated<TicketListItem>;
    filters: { status: string; priority: string; q: string };
    statuses: Option[];
    priorities: Option[];
}>();

const page = usePage<SharedData>();
const title = page.props.auth.is_staff ? 'All Tickets' : 'My Tickets';
const breadcrumbs: BreadcrumbItem[] = [{ title, href: '/tickets' }];

const filters = reactive({ ...props.filters });

let searchTimer: ReturnType<typeof setTimeout> | undefined;
const apply = () => router.get(route('tickets.index'), { ...filters }, { preserveState: true, preserveScroll: true, replace: true });

watch(() => [filters.status, filters.priority], apply);
watch(
    () => filters.q,
    () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(apply, 350);
    },
);
</script>

<template>
    <Head :title="title" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-6 p-4 lg:p-6">
            <PageHeader
                :title="title"
                :description="
                    page.props.auth.is_staff
                        ? `${tickets.total} ticket(s) match these filters, across all offices.`
                        : `${tickets.total} ticket(s) filed by you.`
                "
            >
                <template #actions>
                    <Button as-child>
                        <Link :href="route('tickets.create')"><PlusCircle /> New Ticket</Link>
                    </Button>
                </template>
            </PageHeader>

            <div class="surface-card overflow-hidden">
                <!-- Toolbar -->
                <div class="flex flex-col gap-3 p-3.5 lg:flex-row lg:items-center">
                    <h2 class="card-title shrink-0">Ticket list</h2>
                    <div class="flex flex-1 flex-col gap-2 sm:flex-row lg:justify-end">
                        <div class="relative sm:w-72">
                            <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input v-model="filters.q" placeholder="Search ticket no., subject or asset tag…" class="pl-9" />
                        </div>
                        <select v-model="filters.status" :class="[fieldClass, 'h-10 sm:w-44']" aria-label="Status">
                            <option value="open">Open tickets</option>
                            <option value="overdue">Overdue</option>
                            <option value="backjob">Backjobs</option>
                            <option value="all">All statuses</option>
                            <option v-for="s in statuses" :key="s.value" :value="s.value">{{ s.label }}</option>
                        </select>
                        <select v-model="filters.priority" :class="[fieldClass, 'h-10 sm:w-40']" aria-label="Priority">
                            <option value="">Any priority</option>
                            <option v-for="p in priorities" :key="p.value" :value="p.value">{{ p.label }}</option>
                        </select>
                    </div>
                </div>

                <!-- Desktop table -->
                <div class="hidden overflow-x-auto border-t md:block">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Ticket</th>
                                <th>Office</th>
                                <th>Priority</th>
                                <th>Status</th>
                                <th>Technician</th>
                                <th class="!text-right">Filed</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="t in tickets.data"
                                :key="t.id"
                                class="cursor-pointer"
                                @click="router.visit(route('tickets.show', { ticket: t.ticket_no }))"
                            >
                                <td class="max-w-md">
                                    <div class="flex items-center gap-2">
                                        <span v-if="t.is_backjob" class="badge-soft badge-accent no-dot">Backjob</span>
                                        <Link
                                            :href="route('tickets.show', { ticket: t.ticket_no })"
                                            class="truncate font-semibold hover:text-primary hover:underline"
                                            @click.stop
                                            >{{ t.subject }}</Link
                                        >
                                    </div>
                                    <div class="mt-0.5 truncate text-[11.5px] text-muted-foreground">
                                        <span class="font-mono">{{ t.ticket_no }}</span> · {{ t.category }}
                                        <template v-if="page.props.auth.is_staff"> · {{ t.requester }}</template>
                                    </div>
                                </td>
                                <td class="max-w-56 truncate text-muted-foreground" :title="t.office">{{ t.office }}</td>
                                <td><PriorityBadge v-bind="t.priority" /></td>
                                <td>
                                    <div class="flex items-center gap-1.5">
                                        <StatusBadge v-bind="t.status" />
                                        <span v-if="t.is_overdue" class="badge-soft badge-danger no-dot">Overdue</span>
                                    </div>
                                </td>
                                <td :class="t.technician ? '' : 'text-muted-foreground'">{{ t.technician ?? '—' }}</td>
                                <td class="whitespace-nowrap text-right text-muted-foreground">{{ timeAgo(t.created_at) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile list -->
                <ul class="divide-y border-t md:hidden">
                    <li v-for="t in tickets.data" :key="t.id">
                        <Link :href="route('tickets.show', { ticket: t.ticket_no })" class="block space-y-1.5 px-3.5 py-3 hover:bg-muted/70">
                            <div class="flex items-center justify-between gap-2">
                                <span class="flex items-center gap-1.5 font-mono text-[11.5px] text-muted-foreground">
                                    {{ t.ticket_no }}
                                    <span v-if="t.is_backjob" class="badge-soft badge-accent no-dot">Backjob</span>
                                </span>
                                <StatusBadge v-bind="t.status" />
                            </div>
                            <div class="text-[13.5px] font-semibold">{{ t.subject }}</div>
                            <div class="flex items-center justify-between gap-2 text-[12px] text-muted-foreground">
                                <span class="truncate">{{ t.office }}</span>
                                <PriorityBadge v-bind="t.priority" />
                            </div>
                        </Link>
                    </li>
                </ul>

                <div v-if="!tickets.data.length" class="flex flex-col items-center border-t px-4 py-14 text-center">
                    <span class="grid size-12 place-items-center rounded-lg bg-muted"><Inbox class="size-5 text-muted-foreground" /></span>
                    <p class="mt-3 text-[14px] font-bold">No tickets found</p>
                    <p class="mt-1 text-[12.5px] text-muted-foreground">Try another filter or search.</p>
                </div>

                <div v-if="tickets.total" class="border-t p-3.5">
                    <Pagination :links="tickets.links" :from="tickets.from" :to="tickets.to" :total="tickets.total" />
                </div>
            </div>
        </div>
    </AppLayout>
</template>
