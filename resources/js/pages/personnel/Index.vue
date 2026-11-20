<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import PersonnelStatusBadge from '@/components/PersonnelStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatRange, type Paginated, type PersonnelRequestListItem } from '@/lib/helpdesk';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { CalendarDays, ClipboardList, MapPin, PlusCircle, Search, Users } from 'lucide-vue-next';
import { reactive, watch } from 'vue';

const props = defineProps<{
    requests: Paginated<PersonnelRequestListItem>;
    tabs: string[];
    filters: { tab: string; q: string };
}>();

const page = usePage<SharedData>();
const breadcrumbs: BreadcrumbItem[] = [{ title: 'Personnel Requests', href: '/personnel-requests' }];

const tabLabels: Record<string, string> = {
    active: 'Active',
    pending: 'Pending approval',
    assigned: 'Assigned to me',
    upcoming: 'Upcoming',
    past: 'Past',
    all: 'All',
};

const filters = reactive({ ...props.filters });
let timer: ReturnType<typeof setTimeout> | undefined;
const apply = () => router.get(route('personnel-requests.index'), { ...filters }, { preserveState: true, preserveScroll: true, replace: true });

watch(() => filters.tab, apply);
watch(
    () => filters.q,
    () => {
        clearTimeout(timer);
        timer = setTimeout(apply, 350);
    },
);

const open = (r: PersonnelRequestListItem) => router.visit(route('personnel-requests.show', { personnelRequest: r.request_no }));
</script>

<template>
    <Head title="Personnel Requests" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-6 p-4 lg:p-6">
            <PageHeader title="Personnel Requests" description="Request IT personnel to assist at seminars, meetings, trainings and other events.">
                <template #actions>
                    <Button v-if="page.props.auth.is_staff" variant="outline" as-child>
                        <Link :href="route('personnel-requests.calendar')"><CalendarDays /> Calendar</Link>
                    </Button>
                    <Button as-child>
                        <Link :href="route('personnel-requests.create')"><PlusCircle /> Request personnel</Link>
                    </Button>
                </template>
            </PageHeader>

            <div class="surface-card overflow-hidden">
                <!-- Toolbar -->
                <div class="flex flex-col gap-3 p-3.5 lg:flex-row lg:items-center">
                    <div class="flex flex-wrap gap-1 rounded-lg bg-muted p-1">
                        <button
                            v-for="t in tabs"
                            :key="t"
                            type="button"
                            :class="[
                                'rounded-[5px] px-3 py-1.5 text-[12.5px] font-semibold transition',
                                filters.tab === t ? 'bg-card text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground',
                            ]"
                            @click="filters.tab = t"
                        >
                            {{ tabLabels[t] ?? t }}
                            <span
                                v-if="t === 'pending' && page.props.personnel_pending_count"
                                class="ml-1 rounded-full bg-amber-500 px-1.5 text-[10.5px] text-white"
                                >{{ page.props.personnel_pending_count }}</span
                            >
                        </button>
                    </div>
                    <div class="relative lg:ml-auto lg:w-72">
                        <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input v-model="filters.q" placeholder="Search request no., title or venue…" class="pl-9" />
                    </div>
                </div>

                <!-- Desktop table -->
                <div class="hidden overflow-x-auto border-t md:block">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Request</th>
                                <th>Event date</th>
                                <th>Venue</th>
                                <th v-if="page.props.auth.is_staff">Office</th>
                                <th>Personnel</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="r in requests.data" :key="r.id" class="cursor-pointer" @click="open(r)">
                                <td class="max-w-sm">
                                    <div class="truncate font-semibold">{{ r.title }}</div>
                                    <div class="mt-0.5 text-[11.5px] text-muted-foreground">
                                        <span class="font-mono">{{ r.request_no }}</span> · {{ r.event_type.label }}
                                    </div>
                                </td>
                                <td class="min-w-44 text-muted-foreground">{{ formatRange(r.starts_at, r.ends_at) }}</td>
                                <td class="max-w-48 truncate text-muted-foreground" :title="r.venue">{{ r.venue }}</td>
                                <td v-if="page.props.auth.is_staff" class="max-w-48 truncate text-muted-foreground" :title="r.office">
                                    {{ r.office }}
                                </td>
                                <td class="whitespace-nowrap">
                                    <span class="inline-flex items-center gap-1.5">
                                        <Users class="size-3.5 text-muted-foreground" />
                                        <span class="font-semibold">{{ r.assigned_count ?? 0 }}</span>
                                        <span class="text-muted-foreground">/ {{ r.personnel_count }}</span>
                                    </span>
                                </td>
                                <td><PersonnelStatusBadge v-bind="r.status" /></td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile list -->
                <ul class="divide-y border-t md:hidden">
                    <li v-for="r in requests.data" :key="r.id">
                        <button type="button" class="w-full space-y-1.5 px-3.5 py-3 text-left hover:bg-muted/70" @click="open(r)">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-mono text-[11.5px] text-muted-foreground">{{ r.request_no }}</span>
                                <PersonnelStatusBadge v-bind="r.status" />
                            </div>
                            <div class="text-[13.5px] font-semibold">{{ r.title }}</div>
                            <div class="flex flex-wrap gap-x-3 gap-y-1 text-[12px] text-muted-foreground">
                                <span class="flex items-center gap-1"
                                    ><CalendarDays class="size-3.5" /> {{ formatRange(r.starts_at, r.ends_at) }}</span
                                >
                                <span class="flex items-center gap-1"><MapPin class="size-3.5" /> {{ r.venue }}</span>
                            </div>
                        </button>
                    </li>
                </ul>

                <div v-if="!requests.data.length" class="flex flex-col items-center border-t px-4 py-14 text-center">
                    <span class="grid size-12 place-items-center rounded-lg bg-muted"><ClipboardList class="size-5 text-muted-foreground" /></span>
                    <p class="mt-3 text-[14px] font-bold">No requests here</p>
                    <p class="mt-1 text-[12.5px] text-muted-foreground">Try another tab or search.</p>
                </div>

                <div v-if="requests.total" class="border-t p-3.5">
                    <Pagination :links="requests.links" :from="requests.from" :to="requests.to" :total="requests.total" />
                </div>
            </div>
        </div>
    </AppLayout>
</template>
