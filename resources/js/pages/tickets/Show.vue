<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import PriorityBadge from '@/components/PriorityBadge.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { fieldClass, formatDate, timeAgo, type LabelValue, type TicketListItem } from '@/lib/helpdesk';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    CheckCircle2,
    Circle,
    ClipboardCheck,
    Hand,
    ImagePlus,
    MessageSquare,
    PackageCheck,
    Paperclip,
    PauseCircle,
    Phone,
    PlayCircle,
    Undo2,
    UserCog,
    Wrench,
    XCircle,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref } from 'vue';

interface TimelineEntry {
    id: number;
    type: 'created' | 'status' | 'comment' | 'assigned' | 'released' | 'backjob';
    body: string | null;
    from: string | null;
    to: string | null;
    to_value: string | null;
    user: { name: string; is_staff: boolean } | null;
    at: string | null;
}

const props = defineProps<{
    ticket: TicketListItem & {
        description: string;
        asset_tag: string | null;
        contact_phone: string | null;
        requester: { id: number; name: string; username: string; email: string | null; phone: string | null };
        technician: { id: number; name: string; phone: string | null } | null;
        resolved_at: string | null;
        findings: string | null;
        solution: string | null;
        attachments: { id: number; name: string; is_image: boolean; url: string }[];
        timeline: TimelineEntry[];
        backjob_of: { ticket_no: string; subject: string; technician: string | null; resolved_at: string | null } | null;
        backjobs: { ticket_no: string; status: LabelValue; created_at: string | null }[];
        backjob_until: string | null;
        backjob_days: number;
    };
    can: {
        comment: boolean;
        updateStatus: boolean;
        cancel: boolean;
        accept: boolean;
        release: boolean;
        assign: boolean;
        itemArrived: boolean;
        backjob: boolean;
    };
    technicians: { id: number; name: string; role: string; open_tickets: number; limit: number }[];
    /** IT staff only: whether this ticket is recorded in the Accomplishment system. */
    accomplishment: { id: number | null; error: string | null } | null;
}>();

const page = usePage<SharedData>();
const ticketParam = computed(() => ({ ticket: props.ticket.ticket_no }));

// ---- Assignment (accept / assign / release) ----
const accepting = ref(false);
const accept = () => {
    accepting.value = true;
    router.post(route('tickets.accept', ticketParam.value), {}, { preserveScroll: true, onFinish: () => (accepting.value = false) });
};

const assignForm = useForm({ technician_id: '' as number | '' });
const assign = () => assignForm.post(route('tickets.assign', ticketParam.value), { preserveScroll: true, onSuccess: () => assignForm.reset() });

const releasing = ref(false);
const releaseForm = useForm({ reason: '' });
const release = () =>
    releaseForm.post(route('tickets.release', ticketParam.value), {
        preserveScroll: true,
        onSuccess: () => {
            releasing.value = false;
            releaseForm.reset();
        },
    });

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: 'Tickets', href: '/tickets' },
    { title: props.ticket.ticket_no, href: `/tickets/${props.ticket.ticket_no}` },
]);

// Progress tracker: Submitted -> Acknowledged -> Resolved (On Hold sits on the Acknowledged step).
const steps = ['submitted', 'acknowledged', 'resolved'];
const stepLabels: Record<string, string> = {
    submitted: 'Submitted',
    acknowledged: 'Acknowledged',
    resolved: 'Resolved',
};
const stepIndexMap: Record<string, number> = { submitted: 0, acknowledged: 1, on_hold: 1, resolved: 2 };
const stepIndex = computed(() => stepIndexMap[props.ticket.status.value] ?? -1);
const reachedAt = (step: string) => props.ticket.timeline.findLast((e) => e.to_value === step)?.at ?? null;

const commentForm = useForm({ body: '' });
const postComment = () =>
    commentForm.post(route('tickets.comment', { ticket: props.ticket.ticket_no }), { preserveScroll: true, onSuccess: () => commentForm.reset() });

// ---- Technician work actions ----
const workMode = ref<'hold' | 'resolve' | null>(null);
const holdForm = useForm({ status: 'on_hold', note: '' });
const resolveForm = useForm({ status: 'resolved', findings: '', solution: '' });
const resumeForm = useForm({ status: 'acknowledged', note: '' });
const statusRoute = () => route('tickets.status', ticketParam.value);
const putOnHold = () =>
    holdForm.patch(statusRoute(), {
        preserveScroll: true,
        onSuccess: () => {
            workMode.value = null;
            holdForm.reset();
        },
    });
const resolve = () =>
    resolveForm.patch(statusRoute(), {
        preserveScroll: true,
        onSuccess: () => {
            workMode.value = null;
            resolveForm.reset();
        },
    });
const resume = () => resumeForm.patch(statusRoute(), { preserveScroll: true });

// ---- Office actions ----
const arrivedForm = useForm({ note: '' });
const itemArrived = () =>
    arrivedForm.post(route('tickets.item-arrived', ticketParam.value), { preserveScroll: true, onSuccess: () => arrivedForm.reset() });
const holdReason = computed(() => props.ticket.timeline.findLast((e) => e.to_value === 'on_hold')?.body ?? null);

const cancelling = ref(false);
const cancelForm = useForm({ note: '' });
const submitCancel = () =>
    cancelForm.post(route('tickets.cancel', ticketParam.value), { preserveScroll: true, onSuccess: () => (cancelling.value = false) });

// ---- Backjob (repair failed again after closing) ----
const backjobOpen = ref(false);
const backjobForm = useForm({ reason: '', attachments: [] as File[] });
const backjobInput = ref<HTMLInputElement>();
const backjobPreviews = ref<string[]>([]);
const addBackjobPhotos = (e: Event) => {
    for (const f of Array.from((e.target as HTMLInputElement).files ?? []).slice(0, 5 - backjobForm.attachments.length)) {
        backjobForm.attachments.push(f);
        backjobPreviews.value.push(URL.createObjectURL(f));
    }
    if (backjobInput.value) backjobInput.value.value = '';
};
const removeBackjobPhoto = (i: number) => {
    URL.revokeObjectURL(backjobPreviews.value[i]);
    backjobForm.attachments.splice(i, 1);
    backjobPreviews.value.splice(i, 1);
};
onBeforeUnmount(() => backjobPreviews.value.forEach((u) => URL.revokeObjectURL(u)));
const backjobPhotoError = computed(() => Object.entries(backjobForm.errors).find(([k]) => k.startsWith('attachments'))?.[1]);
const submitBackjob = () => backjobForm.post(route('tickets.backjob', ticketParam.value), { forceFormData: true });

const describe = (e: TimelineEntry) => {
    if (e.type === 'created') return 'filed this ticket';
    if (e.type === 'backjob') return 'requested a backjob';
    if (e.type === 'comment') return 'commented';
    if (e.type === 'status') return `changed status ${e.from ? `from ${e.from} ` : ''}to ${e.to}`;
    if (e.type === 'released') return 'released the ticket back to the open pool';
    return e.body ?? '';
};
</script>

<template>
    <Head :title="`${ticket.ticket_no} · ${ticket.subject}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="grid flex-1 gap-6 p-4 md:p-6 lg:grid-cols-[1fr_320px]">
            <!-- Main column -->
            <div class="min-w-0 space-y-6">
                <header class="space-y-2">
                    <div class="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                        <span class="font-mono">{{ ticket.ticket_no }}</span>
                        <StatusBadge v-bind="ticket.status" />
                        <PriorityBadge v-bind="ticket.priority" />
                        <span
                            v-if="ticket.is_overdue"
                            class="rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-700 dark:bg-red-950 dark:text-red-300"
                            >Overdue</span
                        >
                        <span
                            v-if="ticket.backjob_of"
                            class="inline-flex items-center gap-1 rounded-full bg-orange-100 px-2 py-0.5 text-xs font-semibold text-orange-800 dark:bg-orange-950 dark:text-orange-300"
                        >
                            <Wrench class="size-3" /> Backjob
                        </span>
                    </div>
                    <h1 class="page-title">{{ ticket.subject }}</h1>
                </header>

                <!-- This ticket IS a backjob: link to the original repair -->
                <Link
                    v-if="ticket.backjob_of"
                    :href="route('tickets.show', { ticket: ticket.backjob_of.ticket_no })"
                    class="flex items-start gap-3 rounded-xl border border-orange-300 bg-orange-50 p-4 hover:bg-orange-100/70 dark:border-orange-900 dark:bg-orange-950/40 dark:hover:bg-orange-950/60"
                >
                    <Wrench class="mt-0.5 size-5 shrink-0 text-orange-600" />
                    <span class="text-sm">
                        <span class="font-medium">Backjob of {{ ticket.backjob_of.ticket_no }}</span
                        >: the earlier repair failed again.
                        <span class="block text-muted-foreground">
                            "{{ ticket.backjob_of.subject }}"
                            <template v-if="ticket.backjob_of.technician"> · repaired by {{ ticket.backjob_of.technician }}</template>
                            <template v-if="ticket.backjob_of.resolved_at"> · resolved {{ formatDate(ticket.backjob_of.resolved_at) }}</template>
                        </span>
                    </span>
                </Link>

                <!-- This ticket HAS backjobs -->
                <div
                    v-if="ticket.backjobs.length"
                    class="rounded-xl border border-orange-300 bg-orange-50/60 p-4 text-sm dark:border-orange-900 dark:bg-orange-950/30"
                >
                    <p class="flex items-center gap-2 font-medium">
                        <Wrench class="size-4 text-orange-600" /> The problem came back after this repair
                    </p>
                    <ul class="mt-2 space-y-1">
                        <li v-for="b in ticket.backjobs" :key="b.ticket_no" class="flex flex-wrap items-center gap-2">
                            <Link :href="route('tickets.show', { ticket: b.ticket_no })" class="font-mono text-primary hover:underline">{{
                                b.ticket_no
                            }}</Link>
                            <StatusBadge v-bind="b.status" />
                            <span class="text-xs text-muted-foreground">filed {{ formatDate(b.created_at) }}</span>
                        </li>
                    </ul>
                </div>

                <!-- Progress tracker -->
                <ol v-if="ticket.status.value !== 'cancelled'" class="surface-card grid grid-cols-3 gap-1 p-4">
                    <li v-for="(step, i) in steps" :key="step" class="flex flex-col items-center gap-1 text-center">
                        <div class="flex w-full items-center">
                            <div :class="['h-0.5 flex-1', i === 0 ? 'invisible' : i <= stepIndex ? 'bg-primary' : 'bg-border']" />
                            <CheckCircle2 v-if="i <= stepIndex" class="size-6 shrink-0 text-primary" />
                            <Circle v-else class="size-6 shrink-0 text-muted-foreground/40" />
                            <div :class="['h-0.5 flex-1', i === steps.length - 1 ? 'invisible' : i < stepIndex ? 'bg-primary' : 'bg-border']" />
                        </div>
                        <span :class="['text-xs', i <= stepIndex ? 'font-medium' : 'text-muted-foreground']">{{ stepLabels[step] }}</span>
                        <span class="hidden text-[11px] text-muted-foreground sm:block">{{ reachedAt(step) ? timeAgo(reachedAt(step)) : '' }}</span>
                    </li>
                </ol>

                <!-- On Hold: waiting for parts etc. The office reports when the item arrives. -->
                <section
                    v-if="ticket.status.value === 'on_hold'"
                    class="rounded-xl border border-amber-300 bg-amber-50 p-4 dark:border-amber-900 dark:bg-amber-950/40"
                >
                    <p class="flex items-center gap-2 font-medium"><PauseCircle class="size-5 text-amber-600" /> This ticket is on hold</p>
                    <p v-if="holdReason" class="mt-1 whitespace-pre-line text-sm">{{ holdReason }}</p>
                    <form v-if="can.itemArrived" class="mt-3 space-y-2" @submit.prevent="itemArrived">
                        <p class="text-sm text-muted-foreground">
                            Once the item or part has arrived at your office, let the technician know so they can continue.
                        </p>
                        <textarea
                            v-model="arrivedForm.note"
                            rows="2"
                            :class="fieldClass"
                            placeholder="Note (optional), e.g. Delivered to the front desk"
                        />
                        <InputError :message="arrivedForm.errors.note" />
                        <Button type="submit" :disabled="arrivedForm.processing"><PackageCheck /> Item arrived</Button>
                    </form>
                </section>

                <section class="surface-card p-4 md:p-6">
                    <h2 class="mb-2 text-sm font-medium text-muted-foreground">Problem description</h2>
                    <p class="whitespace-pre-line text-sm leading-relaxed">{{ ticket.description }}</p>

                    <div v-if="ticket.attachments.length" class="mt-4 flex flex-wrap gap-3">
                        <a
                            v-for="a in ticket.attachments"
                            :key="a.id"
                            :href="a.url"
                            target="_blank"
                            rel="noopener"
                            class="group block overflow-hidden rounded-lg border"
                            :title="a.name"
                        >
                            <img v-if="a.is_image" :src="a.url" :alt="a.name" class="size-28 object-cover transition group-hover:opacity-80" />
                            <span v-else class="flex size-28 items-center justify-center gap-1 text-xs"
                                ><Paperclip class="size-4" />{{ a.name }}</span
                            >
                        </a>
                    </div>
                </section>

                <!-- Resolution report (written by the technician) -->
                <section
                    v-if="ticket.status.value === 'resolved' && (ticket.findings || ticket.solution)"
                    class="rounded-xl border border-emerald-300 bg-emerald-50 p-4 dark:border-emerald-900 dark:bg-emerald-950/40"
                >
                    <p class="flex items-center gap-2 font-medium">
                        <CheckCircle2 class="size-5 text-emerald-600" /> Resolved {{ formatDate(ticket.resolved_at) }}
                    </p>
                    <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-medium uppercase text-muted-foreground">Issue found</dt>
                            <dd class="mt-0.5 whitespace-pre-line">{{ ticket.findings }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase text-muted-foreground">Solution</dt>
                            <dd class="mt-0.5 whitespace-pre-line">{{ ticket.solution }}</dd>
                        </div>
                    </dl>
                </section>

                <!-- Backjob: resolved ticket, problem came back within the backjob window -->
                <section v-if="can.backjob" class="rounded-xl border border-orange-300 bg-card p-4 dark:border-orange-900">
                    <div v-if="!backjobOpen" class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <p class="flex items-center gap-2 font-medium"><Wrench class="size-4 text-orange-600" /> Did the problem come back?</p>
                            <p class="text-sm text-muted-foreground">
                                You can request a backjob until {{ formatDate(ticket.backjob_until) }} ({{ ticket.backjob_days }} days after it was
                                resolved). IT will take another look.
                            </p>
                        </div>
                        <Button
                            variant="outline"
                            class="border-orange-400 text-orange-700 hover:bg-orange-50 dark:text-orange-300"
                            @click="backjobOpen = true"
                        >
                            <Wrench /> Request backjob
                        </Button>
                    </div>

                    <form v-else class="space-y-3" @submit.prevent="submitBackjob">
                        <p class="flex items-center gap-2 font-medium"><Wrench class="size-4 text-orange-600" /> Request a backjob</p>
                        <div class="space-y-1.5">
                            <Label for="backjob-reason">What is wrong again?</Label>
                            <textarea
                                id="backjob-reason"
                                v-model="backjobForm.reason"
                                rows="3"
                                required
                                maxlength="3000"
                                :class="fieldClass"
                                placeholder="e.g. The computer turned off again and won't start, same as before."
                            />
                            <InputError :message="backjobForm.errors.reason" />
                        </div>
                        <div class="space-y-1.5">
                            <Label>Photos <span class="text-muted-foreground">(optional, up to 5)</span></Label>
                            <input ref="backjobInput" type="file" accept="image/*" multiple class="hidden" @change="addBackjobPhotos" />
                            <div class="flex flex-wrap gap-2">
                                <div v-for="(src, i) in backjobPreviews" :key="src" class="relative">
                                    <img :src="src" alt="" class="size-20 rounded-lg border object-cover" />
                                    <button
                                        type="button"
                                        class="absolute right-0.5 top-0.5 rounded-full bg-black/60 p-0.5 text-white"
                                        aria-label="Remove photo"
                                        @click="removeBackjobPhoto(i)"
                                    >
                                        <XCircle class="size-4" />
                                    </button>
                                </div>
                                <button
                                    v-if="backjobForm.attachments.length < 5"
                                    type="button"
                                    class="flex size-20 flex-col items-center justify-center gap-1 rounded-lg border border-dashed text-xs text-muted-foreground hover:bg-accent"
                                    @click="backjobInput?.click()"
                                >
                                    <ImagePlus class="size-5" /> Add
                                </button>
                            </div>
                            <InputError :message="backjobPhotoError" />
                        </div>
                        <p class="text-xs text-muted-foreground">
                            A new ticket marked BACKJOB is filed and linked to this one. It goes to the open pool for IT.
                        </p>
                        <div class="flex justify-end gap-2">
                            <Button type="button" variant="ghost" @click="backjobOpen = false">Back</Button>
                            <Button type="submit" :disabled="backjobForm.processing || !backjobForm.reason.trim()">Submit backjob</Button>
                        </div>
                    </form>
                </section>

                <form v-if="cancelling" class="surface-card space-y-2 p-4" @submit.prevent="submitCancel">
                    <Label for="cancel-note">Reason for cancelling (optional)</Label>
                    <textarea id="cancel-note" v-model="cancelForm.note" rows="3" :class="fieldClass" />
                    <InputError :message="cancelForm.errors.note" />
                    <div class="flex justify-end gap-2">
                        <Button type="button" variant="ghost" @click="cancelling = false">Back</Button>
                        <Button type="submit" variant="destructive" :disabled="cancelForm.processing">Cancel ticket</Button>
                    </div>
                </form>

                <!-- Timeline -->
                <section>
                    <h2 class="mb-3 font-medium">Activity</h2>
                    <ol class="relative space-y-4 border-l pl-6">
                        <li v-for="e in ticket.timeline" :key="e.id" class="relative">
                            <span
                                :class="[
                                    'absolute -left-[31px] top-1 flex size-4 items-center justify-center rounded-full ring-4 ring-background',
                                    e.type === 'comment' ? 'bg-sky-500' : e.type === 'created' ? 'bg-primary' : 'bg-muted-foreground',
                                ]"
                            />
                            <div class="text-sm">
                                <span class="font-medium">{{ e.user?.name ?? 'System' }}</span>
                                <span
                                    v-if="e.user?.is_staff"
                                    class="ml-1 rounded bg-primary/10 px-1.5 py-0.5 text-[10px] font-medium uppercase text-primary"
                                    >IT</span
                                >
                                <span class="text-muted-foreground"> {{ describe(e) }}</span>
                                <time class="ml-2 text-xs text-muted-foreground" :datetime="e.at ?? ''" :title="formatDate(e.at)">{{
                                    timeAgo(e.at)
                                }}</time>
                            </div>
                            <p
                                v-if="e.body && e.type !== 'assigned'"
                                :class="[
                                    'mt-1.5 whitespace-pre-line rounded-lg px-3 py-2 text-sm',
                                    e.type === 'comment' ? 'border bg-card' : 'bg-muted/60 italic',
                                ]"
                            >
                                {{ e.body }}
                            </p>
                        </li>
                    </ol>
                </section>

                <form v-if="can.comment" class="space-y-2" @submit.prevent="postComment">
                    <Label for="comment" class="flex items-center gap-1.5"><MessageSquare class="size-4" /> Add a comment</Label>
                    <textarea
                        id="comment"
                        v-model="commentForm.body"
                        rows="3"
                        required
                        maxlength="3000"
                        :class="fieldClass"
                        placeholder="Write an update or question…"
                    />
                    <InputError :message="commentForm.errors.body" />
                    <div class="flex justify-end">
                        <Button type="submit" :disabled="commentForm.processing || !commentForm.body.trim()">Post comment</Button>
                    </div>
                </form>
            </div>

            <!-- Side column -->
            <aside class="space-y-4">
                <p v-if="page.props.errors?.accept" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300">
                    {{ page.props.errors.accept }}
                </p>

                <!-- Accept from pool -->
                <div v-if="can.accept" class="space-y-2 rounded-xl border border-primary/40 bg-primary/5 p-4">
                    <p class="text-sm">This ticket is waiting in the open pool.</p>
                    <Button class="w-full" :disabled="accepting" @click="accept"><Hand /> Accept ticket</Button>
                </div>

                <!-- Dispatcher assign / reassign -->
                <form v-if="can.assign" class="surface-card space-y-2 p-4" @submit.prevent="assign">
                    <h2 class="flex items-center gap-2 font-medium">
                        <UserCog class="size-4" /> {{ ticket.technician ? 'Reassign' : 'Assign technician' }}
                    </h2>
                    <select v-model="assignForm.technician_id" required :class="[fieldClass, 'h-10']" aria-label="Technician">
                        <option value="" disabled>Choose…</option>
                        <option v-for="t in technicians" :key="t.id" :value="t.id" :disabled="t.id === ticket.technician?.id">
                            {{ t.name }} — {{ t.open_tickets }}/{{ t.limit }} active
                        </option>
                    </select>
                    <InputError :message="assignForm.errors.technician_id" />
                    <Button type="submit" variant="outline" class="w-full" :disabled="assignForm.processing || !assignForm.technician_id">
                        {{ ticket.technician ? 'Reassign' : 'Assign' }}
                    </Button>
                </form>

                <!-- Release back to pool -->
                <div v-if="can.release" class="surface-card p-4">
                    <Button v-if="!releasing" variant="ghost" class="w-full text-muted-foreground" @click="releasing = true">
                        <Undo2 /> Release back to pool
                    </Button>
                    <form v-else class="space-y-2" @submit.prevent="release">
                        <Label for="release-reason">Why are you releasing it?</Label>
                        <textarea
                            id="release-reason"
                            v-model="releaseForm.reason"
                            rows="2"
                            required
                            :class="fieldClass"
                            placeholder="e.g. Needs a network specialist"
                        />
                        <InputError :message="releaseForm.errors.reason" />
                        <div class="flex justify-end gap-2">
                            <Button type="button" variant="ghost" size="sm" @click="releasing = false">Back</Button>
                            <Button type="submit" size="sm" :disabled="releaseForm.processing">Release</Button>
                        </div>
                    </form>
                </div>

                <!-- Technician: resolve / put on hold / resume -->
                <div v-if="can.updateStatus" class="surface-card space-y-3 p-4">
                    <h2 class="card-title">Update ticket</h2>

                    <template v-if="!workMode">
                        <Button class="w-full" @click="workMode = 'resolve'"><ClipboardCheck /> Resolve…</Button>
                        <Button v-if="ticket.status.value === 'acknowledged'" variant="outline" class="w-full" @click="workMode = 'hold'">
                            <PauseCircle /> Put on hold…
                        </Button>
                        <Button v-else variant="outline" class="w-full" :disabled="resumeForm.processing" @click="resume"
                            ><PlayCircle /> Resume work</Button
                        >
                        <InputError :message="resumeForm.errors.status" />
                    </template>

                    <form v-else-if="workMode === 'resolve'" class="space-y-2" @submit.prevent="resolve">
                        <Label for="findings">Issue found</Label>
                        <textarea
                            id="findings"
                            v-model="resolveForm.findings"
                            rows="3"
                            required
                            :class="fieldClass"
                            placeholder="What was the problem? e.g. Faulty power supply"
                        />
                        <InputError :message="resolveForm.errors.findings" />
                        <Label for="solution">Solution</Label>
                        <textarea
                            id="solution"
                            v-model="resolveForm.solution"
                            rows="3"
                            required
                            :class="fieldClass"
                            placeholder="What did you do? e.g. Replaced the power supply"
                        />
                        <InputError :message="resolveForm.errors.solution" />
                        <div class="flex justify-end gap-2">
                            <Button type="button" variant="ghost" size="sm" @click="workMode = null">Back</Button>
                            <Button
                                type="submit"
                                size="sm"
                                :disabled="resolveForm.processing || !resolveForm.findings.trim() || !resolveForm.solution.trim()"
                            >
                                Mark resolved
                            </Button>
                        </div>
                    </form>

                    <form v-else class="space-y-2" @submit.prevent="putOnHold">
                        <Label for="hold-note">Why is it on hold?</Label>
                        <textarea
                            id="hold-note"
                            v-model="holdForm.note"
                            rows="3"
                            required
                            :class="fieldClass"
                            placeholder="e.g. Needs a new power supply. The office will buy it and tap 'Item arrived' when it is delivered."
                        />
                        <InputError :message="holdForm.errors.note" />
                        <div class="flex justify-end gap-2">
                            <Button type="button" variant="ghost" size="sm" @click="workMode = null">Back</Button>
                            <Button type="submit" size="sm" :disabled="holdForm.processing || !holdForm.note.trim()">Put on hold</Button>
                        </div>
                    </form>
                </div>

                <dl class="surface-card divide-y text-sm">
                    <div class="px-4 py-3">
                        <dt class="text-xs text-muted-foreground">Office</dt>
                        <dd class="font-medium">{{ ticket.office }}</dd>
                    </div>
                    <div class="px-4 py-3">
                        <dt class="text-xs text-muted-foreground">Category</dt>
                        <dd>{{ ticket.category }}</dd>
                    </div>
                    <div class="px-4 py-3">
                        <dt class="text-xs text-muted-foreground">Requested by</dt>
                        <dd>{{ ticket.requester.name }}</dd>
                        <dd v-if="ticket.contact_phone || ticket.requester.phone" class="mt-0.5 flex items-center gap-1 text-muted-foreground">
                            <Phone class="size-3.5" />
                            <a :href="`tel:${ticket.contact_phone || ticket.requester.phone}`" class="hover:underline">{{
                                ticket.contact_phone || ticket.requester.phone
                            }}</a>
                        </dd>
                    </div>
                    <div class="px-4 py-3">
                        <dt class="text-xs text-muted-foreground">Technician</dt>
                        <dd>{{ ticket.technician?.name ?? 'Not yet assigned' }}</dd>
                        <dd v-if="ticket.technician?.phone" class="mt-0.5 flex items-center gap-1 text-muted-foreground">
                            <Phone class="size-3.5" />
                            <a :href="`tel:${ticket.technician.phone}`" class="hover:underline">{{ ticket.technician.phone }}</a>
                        </dd>
                    </div>
                    <div v-if="ticket.asset_tag" class="px-4 py-3">
                        <dt class="text-xs text-muted-foreground">PC / asset no.</dt>
                        <dd class="font-mono">{{ ticket.asset_tag }}</dd>
                    </div>
                    <div class="px-4 py-3">
                        <dt class="text-xs text-muted-foreground">Filed</dt>
                        <dd>{{ formatDate(ticket.created_at) }}</dd>
                    </div>
                    <div class="px-4 py-3">
                        <dt class="text-xs text-muted-foreground">Target fix by</dt>
                        <dd :class="ticket.is_overdue ? 'font-medium text-red-600' : ''">{{ formatDate(ticket.due_at) }}</dd>
                    </div>
                    <div v-if="accomplishment" class="px-4 py-3">
                        <dt class="text-xs text-muted-foreground">Accomplishment</dt>
                        <dd v-if="accomplishment.id" class="font-medium text-primary">Recorded (#{{ accomplishment.id }})</dd>
                        <dd v-else-if="accomplishment.error" class="text-amber-700 dark:text-amber-400">
                            Not yet recorded: {{ accomplishment.error }}
                        </dd>
                        <dd v-else class="text-muted-foreground">Recorded when the ticket is resolved</dd>
                    </div>
                </dl>

                <Button v-if="can.cancel && !cancelling" variant="ghost" class="w-full text-muted-foreground" @click="cancelling = true">
                    <XCircle /> Cancel this ticket
                </Button>
            </aside>
        </div>
    </AppLayout>
</template>
