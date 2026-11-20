<script setup lang="ts">
import PriorityBadge from '@/components/PriorityBadge.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { timeAgo, type LabelValue } from '@/lib/helpdesk';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Hand, Inbox, LoaderCircle } from 'lucide-vue-next';
import { onBeforeUnmount, onMounted, ref } from 'vue';

interface Job {
    ticket_no: string;
    subject: string;
    office: string;
    category: string | null;
    priority: LabelValue;
    status: LabelValue;
    requester: string | null;
    is_overdue: boolean;
    due_at: string | null;
    created_at: string | null;
}

const props = defineProps<{ pool: Job[]; mine: Job[]; limit: number; filteredBySkills: boolean }>();

const page = usePage<SharedData>();
const breadcrumbs: BreadcrumbItem[] = [{ title: 'My Jobs', href: '/tech/jobs' }];
const accepting = ref<string | null>(null);

const accept = (job: Job) => {
    accepting.value = job.ticket_no;
    router.post(route('tickets.accept', { ticket: job.ticket_no }), {}, { onFinish: () => (accepting.value = null) });
};

// Keep the pool fresh so two technicians don't chase the same ticket.
let timer: ReturnType<typeof setInterval>;
onMounted(() => (timer = setInterval(() => router.reload({ only: ['pool', 'mine', 'pool_count'] }), 15_000)));
onBeforeUnmount(() => clearInterval(timer));

const atLimit = () => props.mine.length >= props.limit;
</script>

<template>
    <Head title="My Jobs" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
            <div>
                <h1 class="page-title">My Jobs</h1>
                <p class="page-subtitle">Accept tickets from the open pool. You can hold up to {{ limit }} active tickets.</p>
            </div>

            <p v-if="page.props.errors?.accept" class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300">
                {{ page.props.errors.accept }}
            </p>

            <section>
                <h2 class="mb-3 flex items-center gap-2 font-medium">
                    My active tickets
                    <span :class="['rounded-full px-2 py-0.5 text-xs', atLimit() ? 'bg-red-100 text-red-700' : 'bg-muted']"
                        >{{ mine.length }} / {{ limit }}</span
                    >
                </h2>
                <ul v-if="mine.length" class="surface-card divide-y">
                    <li v-for="t in mine" :key="t.ticket_no">
                        <Link
                            :href="route('tickets.show', { ticket: t.ticket_no })"
                            class="flex flex-col gap-1 px-4 py-3 hover:bg-accent/50 sm:flex-row sm:items-center sm:gap-4"
                        >
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-medium">{{ t.subject }}</span>
                                <span class="block truncate text-xs text-muted-foreground">{{ t.ticket_no }} · {{ t.office }}</span>
                            </span>
                            <span class="flex items-center gap-3">
                                <PriorityBadge v-bind="t.priority" />
                                <StatusBadge v-bind="t.status" />
                                <span v-if="t.is_overdue" class="text-xs font-medium text-red-600">Overdue</span>
                            </span>
                        </Link>
                    </li>
                </ul>
                <p v-else class="rounded-xl border border-dashed px-4 py-8 text-center text-sm text-muted-foreground">
                    No active tickets. Accept one below.
                </p>
            </section>

            <section>
                <h2 class="mb-1 flex items-center gap-2 font-medium"><Inbox class="size-4" /> Open pool ({{ pool.length }})</h2>
                <p v-if="filteredBySkills" class="mb-3 text-xs text-muted-foreground">Showing only categories you're assigned to.</p>
                <div v-if="pool.length" class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                    <article v-for="t in pool" :key="t.ticket_no" class="surface-card flex flex-col gap-3 p-4">
                        <div class="flex items-center justify-between gap-2">
                            <PriorityBadge v-bind="t.priority" />
                            <span class="text-xs text-muted-foreground">{{ timeAgo(t.created_at) }}</span>
                        </div>
                        <Link :href="route('tickets.show', { ticket: t.ticket_no })" class="space-y-1">
                            <h3 class="font-medium leading-snug hover:underline">{{ t.subject }}</h3>
                            <p class="text-sm text-muted-foreground">{{ t.office }}</p>
                            <p class="text-xs text-muted-foreground">{{ t.category }} · {{ t.requester }} · {{ t.ticket_no }}</p>
                        </Link>
                        <p v-if="t.is_overdue" class="text-xs font-medium text-red-600">Overdue</p>
                        <Button class="mt-auto w-full" :disabled="accepting !== null || atLimit()" @click="accept(t)">
                            <LoaderCircle v-if="accepting === t.ticket_no" class="animate-spin" />
                            <Hand v-else />
                            Accept
                        </Button>
                    </article>
                </div>
                <p v-else class="rounded-xl border border-dashed px-4 py-12 text-center text-sm text-muted-foreground">
                    The pool is empty. Nice work! 🎉
                </p>
            </section>
        </div>
    </AppLayout>
</template>
