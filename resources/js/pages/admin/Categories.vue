<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { fieldClass, formatDate, type Paginated } from '@/lib/helpdesk';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { Database, LoaderCircle, Pencil, PlusCircle, Search, Tags } from 'lucide-vue-next';
import { reactive, ref, watch } from 'vue';

/** is_online in Accomplishment: 0 = not shown, 1 = New Ticket, 2 = personnel request. */
type ShowIn = 0 | 1 | 2;

interface CategoryRow {
    id: number;
    description: string;
    remarks: string;
    show_in: ShowIn;
    tickets: number;
    requests: number;
    updated_at: string | null;
}

const props = defineProps<{
    categories: Paginated<CategoryRow>;
    filters: { q: string; status: 'all' | 'ticket' | 'event' | 'hidden' };
    counts: { total: number; ticket: number; event: number };
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Categories', href: '/admin/categories' }];

const showInOptions: { value: ShowIn; label: string; badge: string }[] = [
    { value: 1, label: 'New Ticket', badge: 'badge-primary' },
    { value: 2, label: 'Personnel request', badge: 'badge-violet' },
    { value: 0, label: 'Not shown', badge: 'badge-neutral' },
];
const badgeFor = (v: ShowIn) => showInOptions.find((o) => o.value === v)?.badge ?? 'badge-neutral';

const filters = reactive({ ...props.filters });
let timer: ReturnType<typeof setTimeout> | undefined;
const apply = () => router.get(route('admin.categories.index'), { ...filters }, { preserveState: true, preserveScroll: true, replace: true });
watch(() => filters.status, apply);
watch(
    () => filters.q,
    () => {
        clearTimeout(timer);
        timer = setTimeout(apply, 350);
    },
);

const saving = ref<number | null>(null);
const setShowIn = (c: CategoryRow, event: Event) => {
    const value = Number((event.target as HTMLSelectElement).value) as ShowIn;
    if (value === c.show_in) return;
    saving.value = c.id;
    router.patch(
        route('admin.categories.show-in', { category: c.id }),
        { show_in: value },
        { preserveScroll: true, onFinish: () => (saving.value = null) },
    );
};
</script>

<template>
    <Head title="Categories" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-6 p-4 lg:p-6">
            <PageHeader
                title="Categories"
                :icon="Tags"
                :description="`${counts.ticket} in New Ticket, ${counts.event} in personnel requests, ${counts.total} in total.`"
            >
                <template #actions>
                    <Button as-child>
                        <Link :href="route('admin.categories.create')"><PlusCircle /> Add category</Link>
                    </Button>
                </template>
            </PageHeader>

            <div
                class="flex items-start gap-2.5 rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-[13px] text-sky-900 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-200"
            >
                <Database class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                <p>
                    These categories are saved in the <strong>Accomplishment</strong> database on ITU-SERVER and shared with that system. Use
                    <strong>Show in</strong> to choose where each one is used: <strong>New Ticket</strong> ("What kind of problem?", is_online = 1) or
                    <strong>Personnel request</strong> ("Type of event", is_online = 2). Categories can't be deleted because accomplishments use them.
                    Choose "Not shown" instead.
                </p>
            </div>

            <div class="surface-card overflow-hidden">
                <!-- Toolbar -->
                <div class="flex flex-col gap-3 p-3.5 lg:flex-row lg:items-center">
                    <h2 class="card-title shrink-0">Category list</h2>
                    <div class="flex flex-1 flex-col gap-2 sm:flex-row lg:justify-end">
                        <div class="relative sm:w-72">
                            <Search
                                class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <Input v-model="filters.q" placeholder="Search categories…" class="pl-9" aria-label="Search categories" />
                        </div>
                        <select v-model="filters.status" :class="[fieldClass, 'h-10 sm:w-52']" aria-label="Filter by where it is shown">
                            <option value="all">All categories</option>
                            <option value="ticket">New Ticket</option>
                            <option value="event">Personnel request</option>
                            <option value="hidden">Not shown</option>
                        </select>
                    </div>
                </div>

                <div class="overflow-x-auto border-t">
                    <table class="data-table min-w-[780px]">
                        <thead>
                            <tr>
                                <th scope="col">Category</th>
                                <th scope="col">Remarks</th>
                                <th scope="col">Used by</th>
                                <th scope="col">Show in</th>
                                <th scope="col" class="!text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="c in categories.data" :key="c.id">
                                <td>
                                    <div class="font-semibold">{{ c.description }}</div>
                                    <div class="text-[11.5px] text-muted-foreground">
                                        ID {{ c.id }}<template v-if="c.updated_at"> · updated {{ formatDate(c.updated_at) }}</template>
                                    </div>
                                </td>
                                <td>
                                    <span :class="['badge-soft no-dot', c.remarks === 'Resolved' ? 'badge-success' : 'badge-neutral']">{{
                                        c.remarks
                                    }}</span>
                                </td>
                                <td class="whitespace-nowrap text-[12px] text-muted-foreground">
                                    {{ c.tickets }} ticket(s) · {{ c.requests }} request(s)
                                </td>
                                <td>
                                    <div class="flex items-center gap-2">
                                        <span :class="['badge-soft size-fit !px-1.5', badgeFor(c.show_in)]" aria-hidden="true" />
                                        <select
                                            :value="c.show_in"
                                            :disabled="saving === c.id"
                                            :class="[fieldClass, 'h-9 w-48 py-1']"
                                            :aria-label="`Where ${c.description} is shown`"
                                            @change="setShowIn(c, $event)"
                                        >
                                            <option v-for="o in showInOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
                                        </select>
                                        <LoaderCircle v-if="saving === c.id" class="size-4 animate-spin text-muted-foreground" />
                                    </div>
                                </td>
                                <td>
                                    <div class="flex justify-end">
                                        <Button variant="ghost" size="sm" as-child>
                                            <Link :href="route('admin.categories.edit', { category: c.id })" :aria-label="`Edit ${c.description}`"
                                                ><Pencil /> Edit</Link
                                            >
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-if="!categories.data.length" class="border-t px-4 py-12 text-center text-[13px] text-muted-foreground">
                    No categories found.
                </div>

                <div v-if="categories.total" class="border-t p-3.5">
                    <Pagination :links="categories.links" :from="categories.from" :to="categories.to" :total="categories.total" />
                </div>
            </div>
        </div>
    </AppLayout>
</template>
