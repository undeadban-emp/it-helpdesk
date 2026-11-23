<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import PersonnelStatusBadge from '@/components/PersonnelStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import AppLayout from '@/layouts/AppLayout.vue';
import { fieldClass, formatDate, formatRange, type Option } from '@/lib/helpdesk';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Ban,
    CalendarDays,
    CheckCircle2,
    ClipboardCheck,
    MapPin,
    Phone,
    Send,
    ThumbsDown,
    ThumbsUp,
    UserCheck,
    Users,
} from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

interface Conflict {
    request_no: string;
    title: string;
    starts_at: string;
    ends_at: string;
}
interface StaffOption {
    id: number;
    name: string;
    role: string;
    open_tickets: number;
    assigned: boolean;
    conflicts: Conflict[];
}
interface TimelineItem {
    id: number;
    type: string;
    body: string | null;
    from: string | null;
    to: string | null;
    user: { name: string; is_staff: boolean } | null;
    at: string;
}
interface RequestDetail {
    request_no: string;
    title: string;
    event_type: Option;
    office: string;
    venue: string;
    starts_at: string;
    ends_at: string;
    personnel_count: number;
    status: Option;
    roles_needed: string[];
    equipment: string[];
    equipment_other: string | null;
    purpose: string | null;
    contact_name: string | null;
    contact_phone: string | null;
    requester: { id: number; name: string; email: string | null; phone: string | null };
    decision: { by: string | null; at: string; note: string | null } | null;
    completed_at: string | null;
    memo: { name: string; url: string } | null;
    personnel: { id: number; name: string; phone: string | null; accomplishment?: { id: number | null; error: string | null } | null }[];
    timeline: TimelineItem[];
    can: { comment: boolean; decide: boolean; assign: boolean; complete: boolean; cancel: boolean };
    staff: StaffOption[];
}

const props = defineProps<{ request: RequestDetail }>();
const r = computed(() => props.request);
const key = computed(() => ({ personnelRequest: r.value.request_no }));

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: 'Personnel Requests', href: '/personnel-requests' },
    { title: r.value.request_no, href: `/personnel-requests/${r.value.request_no}` },
]);

// ---- Note dialog (approve / decline / complete / cancel) ------------------------------
type NoteAction = 'approve' | 'decline' | 'complete' | 'cancel';
const dialogs: Record<NoteAction, { title: string; text: string; label: string; button: string; required: boolean; danger?: boolean }> = {
    approve: {
        title: 'Approve request',
        text: 'You can assign personnel after approving.',
        label: 'Note to the office (optional)',
        button: 'Approve',
        required: false,
    },
    decline: {
        title: 'Decline request',
        text: 'The office will see your reason.',
        label: 'Reason (required)',
        button: 'Decline',
        required: true,
        danger: true,
    },
    complete: {
        title: 'Mark as completed',
        text: 'Confirm the event is done.',
        label: 'Remarks (optional)',
        button: 'Mark completed',
        required: false,
    },
    cancel: {
        title: 'Cancel request',
        text: 'Assigned personnel will be told.',
        label: 'Reason (optional)',
        button: 'Cancel request',
        required: false,
        danger: true,
    },
};
const activeAction = ref<NoteAction | null>(null);
const noteForm = useForm({ note: '' });
const openDialog = (a: NoteAction) => {
    noteForm.reset();
    noteForm.clearErrors();
    activeAction.value = a;
};
const submitNote = () => {
    if (!activeAction.value) return;
    noteForm.post(route(`personnel-requests.${activeAction.value}`, key.value), {
        preserveScroll: true,
        onSuccess: () => (activeAction.value = null),
    });
};

// ---- Assign panel ---------------------------------------------------------------
const assignForm = useForm({ personnel: [] as number[] });
const syncAssigned = () => (assignForm.personnel = r.value.staff.filter((s) => s.assigned).map((s) => s.id));
watch(() => r.value.staff, syncAssigned, { immediate: true });
const toggleStaff = (id: number) => {
    const i = assignForm.personnel.indexOf(id);
    if (i === -1) assignForm.personnel.push(id);
    else assignForm.personnel.splice(i, 1);
};
const selectedConflicts = computed(() => r.value.staff.filter((s) => assignForm.personnel.includes(s.id) && s.conflicts.length));
const assignDirty = computed(() => {
    const now = [...assignForm.personnel].sort().join(',');
    const before = r.value.staff
        .filter((s) => s.assigned)
        .map((s) => s.id)
        .sort()
        .join(',');
    return now !== before;
});
const saveAssignment = () => assignForm.post(route('personnel-requests.assign', key.value), { preserveScroll: true });

// ---- Comments ---------------------------------------------------------------------
const commentForm = useForm({ body: '' });
const sendComment = () =>
    commentForm.post(route('personnel-requests.comment', key.value), { preserveScroll: true, onSuccess: () => commentForm.reset() });

const timelineText = (t: TimelineItem) => {
    const who = t.user?.name ?? 'System';
    switch (t.type) {
        case 'created':
            return `${who} submitted the request`;
        case 'assigned':
            return `${who} ${t.body}`;
        case 'status':
            return `${who} changed status${t.from ? ` from ${t.from}` : ''} to ${t.to}`;
        default:
            return who;
    }
};
</script>

<template>
    <Head :title="`${r.request_no} · ${r.title}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto grid w-full max-w-6xl gap-4 p-4 md:p-6 lg:grid-cols-[1fr_360px]">
            <!-- Main column -->
            <div class="flex min-w-0 flex-col gap-4">
                <div class="surface-card p-4 md:p-5">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-mono text-sm text-muted-foreground">{{ r.request_no }}</span>
                        <PersonnelStatusBadge v-bind="r.status" />
                        <span class="rounded bg-muted px-1.5 py-0.5 text-xs">{{ r.event_type.label }}</span>
                    </div>
                    <h1 class="page-title mt-2">{{ r.title }}</h1>
                    <div class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                        <div class="flex items-start gap-2">
                            <CalendarDays class="mt-0.5 size-4 shrink-0 text-muted-foreground" /> {{ formatRange(r.starts_at, r.ends_at) }}
                        </div>
                        <div class="flex items-start gap-2"><MapPin class="mt-0.5 size-4 shrink-0 text-muted-foreground" /> {{ r.venue }}</div>
                        <div class="flex items-start gap-2">
                            <Users class="mt-0.5 size-4 shrink-0 text-muted-foreground" /> {{ r.personnel_count }} IT personnel needed
                        </div>
                        <div class="text-muted-foreground">{{ r.office }}</div>
                    </div>

                    <!-- Actions -->
                    <div v-if="r.can.decide || r.can.complete || r.can.cancel" class="mt-4 flex flex-wrap gap-2 border-t pt-4">
                        <Button v-if="r.can.decide" @click="openDialog('approve')"><ThumbsUp /> Approve</Button>
                        <Button v-if="r.can.decide" variant="outline" class="text-red-600" @click="openDialog('decline')"
                            ><ThumbsDown /> Decline</Button
                        >
                        <Button v-if="r.can.complete" @click="openDialog('complete')"><ClipboardCheck /> Mark completed</Button>
                        <Button v-if="r.can.cancel" variant="ghost" class="text-red-600" @click="openDialog('cancel')"><Ban /> Cancel request</Button>
                    </div>

                    <div
                        v-if="r.decision?.note"
                        :class="[
                            'mt-4 rounded-lg px-4 py-3 text-sm',
                            r.status.value === 'declined'
                                ? 'bg-red-50 text-red-800 dark:bg-red-950/40 dark:text-red-300'
                                : 'bg-sky-50 text-sky-900 dark:bg-sky-950/40 dark:text-sky-200',
                        ]"
                    >
                        <span class="font-medium">{{ r.status.value === 'declined' ? 'Declined' : 'Approved' }} by {{ r.decision.by }}:</span>
                        {{ r.decision.note }}
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div class="surface-card p-4">
                        <h2 class="mb-2 text-sm font-medium">Roles needed</h2>
                        <div v-if="r.roles_needed.length" class="flex flex-wrap gap-1.5">
                            <span v-for="x in r.roles_needed" :key="x" class="rounded-full bg-muted px-2.5 py-0.5 text-xs">{{ x }}</span>
                        </div>
                        <p v-else class="text-sm text-muted-foreground">Not specified</p>
                    </div>
                    <div class="surface-card p-4">
                        <h2 class="mb-2 text-sm font-medium">Equipment needed</h2>
                        <div v-if="r.equipment.length || r.equipment_other" class="flex flex-wrap gap-1.5">
                            <span v-for="x in r.equipment" :key="x" class="rounded-full bg-muted px-2.5 py-0.5 text-xs">{{ x }}</span>
                            <span v-if="r.equipment_other" class="rounded-full bg-muted px-2.5 py-0.5 text-xs">{{ r.equipment_other }}</span>
                        </div>
                        <p v-else class="text-sm text-muted-foreground">None</p>
                    </div>
                </div>

                <div v-if="r.purpose || r.memo" class="surface-card p-4">
                    <template v-if="r.purpose">
                        <h2 class="mb-1 text-sm font-medium">Purpose / details</h2>
                        <p class="whitespace-pre-line text-sm">{{ r.purpose }}</p>
                    </template>
                    <template v-if="r.memo">
                        <h2 class="mb-2 mt-3 text-sm font-medium">Memo</h2>
                        <a :href="r.memo.url" target="_blank" rel="noopener">
                            <img :src="r.memo.url" :alt="r.memo.name" class="max-h-72 rounded-lg border hover:opacity-90" />
                        </a>
                    </template>
                </div>

                <!-- Timeline -->
                <div class="surface-card p-4">
                    <h2 class="mb-3 text-sm font-medium">Activity</h2>
                    <ol class="space-y-4">
                        <li v-for="t in [...r.timeline].reverse()" :key="t.id" class="flex gap-3">
                            <div :class="['mt-1 size-2.5 shrink-0 rounded-full', t.user?.is_staff ? 'bg-primary' : 'bg-muted-foreground/40']" />
                            <div class="min-w-0 flex-1">
                                <div class="text-sm font-medium">{{ timelineText(t) }}</div>
                                <p v-if="t.body && t.type !== 'assigned'" class="mt-1 whitespace-pre-line rounded-lg bg-muted/60 px-3 py-2 text-sm">
                                    {{ t.body }}
                                </p>
                                <div class="mt-0.5 text-xs text-muted-foreground">{{ formatDate(t.at) }}</div>
                            </div>
                        </li>
                    </ol>

                    <form v-if="r.can.comment" class="mt-4 flex gap-2 border-t pt-4" @submit.prevent="sendComment">
                        <textarea v-model="commentForm.body" rows="2" :class="[fieldClass, 'flex-1']" placeholder="Write a comment…" />
                        <Button type="submit" size="icon" :disabled="commentForm.processing || !commentForm.body.trim()" aria-label="Send comment"
                            ><Send
                        /></Button>
                    </form>
                    <InputError :message="commentForm.errors.body" />
                </div>
            </div>

            <!-- Side column -->
            <aside class="flex flex-col gap-4">
                <div class="surface-card p-4">
                    <h2 class="mb-2 text-sm font-medium">Requested by</h2>
                    <div class="text-sm font-medium">{{ r.requester.name }}</div>
                    <div class="text-xs text-muted-foreground">{{ r.office }}</div>
                    <template v-if="r.contact_name || r.contact_phone">
                        <h2 class="mb-1 mt-3 text-sm font-medium">Contact on the day</h2>
                        <div class="text-sm">{{ r.contact_name }}</div>
                        <a
                            v-if="r.contact_phone"
                            :href="`tel:${r.contact_phone}`"
                            class="flex items-center gap-1 text-sm text-primary hover:underline"
                        >
                            <Phone class="size-3.5" /> {{ r.contact_phone }}
                        </a>
                    </template>
                </div>

                <div class="surface-card p-4">
                    <h2 class="mb-2 flex items-center justify-between text-sm font-medium">
                        Assigned personnel
                        <span class="text-xs font-normal text-muted-foreground">{{ r.personnel.length }} / {{ r.personnel_count }}</span>
                    </h2>
                    <ul v-if="r.personnel.length" class="space-y-1.5">
                        <li v-for="p in r.personnel" :key="p.id" class="text-sm">
                            <div class="flex items-center justify-between gap-2">
                                <span class="flex items-center gap-1.5"><UserCheck class="size-4 text-emerald-600" /> {{ p.name }}</span>
                                <a v-if="p.phone" :href="`tel:${p.phone}`" class="text-xs text-primary hover:underline">{{ p.phone }}</a>
                            </div>
                            <!-- IT staff only: recorded in the Accomplishment system when the request is completed -->
                            <p v-if="p.accomplishment && r.status.value === 'completed'" class="pl-5.5 mt-0.5 text-[11.5px]">
                                <span v-if="p.accomplishment.id" class="text-primary">Accomplishment: recorded (#{{ p.accomplishment.id }})</span>
                                <span v-else-if="p.accomplishment.error" class="text-amber-700 dark:text-amber-400"
                                    >Accomplishment: {{ p.accomplishment.error }}</span
                                >
                            </p>
                        </li>
                    </ul>
                    <p v-else class="text-sm text-muted-foreground">
                        {{ r.status.value === 'pending' ? 'Personnel are assigned after approval.' : 'Nobody assigned yet.' }}
                    </p>
                    <p v-if="r.completed_at" class="mt-3 flex items-center gap-1 text-xs text-emerald-700 dark:text-emerald-400">
                        <CheckCircle2 class="size-3.5" /> Completed {{ formatDate(r.completed_at) }}
                    </p>
                </div>

                <!-- Dispatcher: assign -->
                <div v-if="r.can.assign" class="surface-card p-4">
                    <h2 class="text-sm font-medium">Assign IT staff</h2>
                    <p class="mb-3 text-xs text-muted-foreground">
                        Tick the people who will assist. Staff with another event at the same time are marked.
                    </p>
                    <ul class="max-h-80 space-y-1 overflow-y-auto pr-1">
                        <li v-for="s in r.staff" :key="s.id">
                            <label
                                :class="[
                                    'flex cursor-pointer items-start gap-2 rounded-lg border px-3 py-2 text-sm',
                                    assignForm.personnel.includes(s.id) ? 'border-primary bg-primary/5' : '',
                                ]"
                            >
                                <input
                                    type="checkbox"
                                    class="mt-0.5 size-4"
                                    :checked="assignForm.personnel.includes(s.id)"
                                    @change="toggleStaff(s.id)"
                                />
                                <span class="min-w-0 flex-1">
                                    <span class="font-medium">{{ s.name }}</span>
                                    <span class="block text-xs text-muted-foreground"> {{ s.role }} · {{ s.open_tickets }} open tickets </span>
                                    <span
                                        v-for="c in s.conflicts"
                                        :key="c.request_no"
                                        class="mt-1 flex items-start gap-1 text-xs text-amber-700 dark:text-amber-400"
                                    >
                                        <AlertTriangle class="mt-0.5 size-3 shrink-0" />
                                        Busy: {{ c.request_no }} "{{ c.title }}", {{ formatRange(c.starts_at, c.ends_at) }}
                                    </span>
                                </span>
                            </label>
                        </li>
                    </ul>
                    <p
                        v-if="selectedConflicts.length"
                        class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:bg-amber-950/40 dark:text-amber-300"
                    >
                        {{ selectedConflicts.map((s) => s.name).join(', ') }} {{ selectedConflicts.length > 1 ? 'have' : 'has' }} another event at
                        this time. You can still assign them.
                    </p>
                    <p v-if="assignForm.personnel.length < r.personnel_count" class="mt-2 text-xs text-muted-foreground">
                        The office asked for {{ r.personnel_count }}; {{ assignForm.personnel.length }} selected.
                    </p>
                    <InputError :message="Object.entries(assignForm.errors).find(([k]) => k.startsWith('personnel'))?.[1]" />
                    <Button class="mt-3 w-full" :disabled="assignForm.processing || !assignDirty" @click="saveAssignment">Save assignment</Button>
                </div>
            </aside>
        </div>

        <!-- Note dialog -->
        <Dialog :open="activeAction !== null" @update:open="(v: boolean) => !v && (activeAction = null)">
            <DialogContent v-if="activeAction">
                <DialogHeader>
                    <DialogTitle>{{ dialogs[activeAction].title }}</DialogTitle>
                    <DialogDescription>{{ dialogs[activeAction].text }}</DialogDescription>
                </DialogHeader>
                <form class="grid gap-2" @submit.prevent="submitNote">
                    <label for="note" class="text-sm font-medium">{{ dialogs[activeAction].label }}</label>
                    <textarea id="note" v-model="noteForm.note" rows="3" :class="fieldClass" />
                    <InputError :message="noteForm.errors.note" />
                    <DialogFooter class="mt-2">
                        <Button type="button" variant="ghost" @click="activeAction = null">Back</Button>
                        <Button
                            type="submit"
                            :variant="dialogs[activeAction].danger ? 'destructive' : 'default'"
                            :disabled="noteForm.processing || (dialogs[activeAction].required && !noteForm.note.trim())"
                        >
                            {{ dialogs[activeAction].button }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
