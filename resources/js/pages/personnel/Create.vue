<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { fieldClass, type Office, type Option } from '@/lib/helpdesk';
import { type BreadcrumbItem } from '@/types';
import { showFormProblems, showServerErrors, type FormProblem } from '@/lib/alerts';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ImagePlus, LoaderCircle, Lock, X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref } from 'vue';

const props = defineProps<{
    offices: Office[];
    options: { event_types: Option[]; roles: Option[]; equipment: Option[] };
    defaults: { office_code: string | null; contact_name: string | null; contact_phone: string | null };
    officeLocked: boolean;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Personnel Requests', href: '/personnel-requests' },
    { title: 'New Request', href: '/personnel-requests/create' },
];

const form = useForm({
    office_code: props.defaults.office_code ?? '',
    title: '',
    event_type: props.options.event_types[0]?.value ?? '',
    venue: '',
    starts_at: '',
    ends_at: '',
    personnel_count: 1,
    roles_needed: [] as string[],
    equipment: [] as string[],
    equipment_other: '',
    purpose: '',
    contact_name: props.defaults.contact_name ?? '',
    contact_phone: props.defaults.contact_phone ?? '',
    memo: null as File | null,
});

// The browser can't pick a time in the past.
const minDateTime = computed(() => {
    const d = new Date(Date.now() - new Date().getTimezoneOffset() * 60000);
    return d.toISOString().slice(0, 16);
});

const toggle = (list: string[], value: string) => {
    const i = list.indexOf(value);
    if (i === -1) list.push(value);
    else list.splice(i, 1);
};

const memoInput = ref<HTMLInputElement>();
const memoPreview = ref<string | null>(null);
const pickMemo = (e: Event) => {
    const file = (e.target as HTMLInputElement).files?.[0] ?? null;
    if (memoPreview.value) URL.revokeObjectURL(memoPreview.value);
    form.memo = file;
    memoPreview.value = file ? URL.createObjectURL(file) : null;
};
const clearMemo = () => {
    if (memoPreview.value) URL.revokeObjectURL(memoPreview.value);
    form.memo = null;
    memoPreview.value = null;
    if (memoInput.value) memoInput.value.value = '';
};
onBeforeUnmount(() => memoPreview.value && URL.revokeObjectURL(memoPreview.value));

// Suggest an end time 3 hours after the start.
const onStartChange = () => {
    if (form.starts_at && !form.ends_at) {
        const d = new Date(form.starts_at);
        d.setHours(d.getHours() + 3);
        form.ends_at = new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
    }
};

const listError = (key: string) => Object.entries(form.errors).find(([k]) => k.startsWith(key))?.[1];

/** Check the required fields first; a SweetAlert lists what is missing and the fields turn red. */
const submit = () => {
    const missing: FormProblem[] = [
        ...(!form.title.trim() ? [{ id: 'title', message: 'Enter the event title.' }] : []),
        ...(!form.event_type ? [{ id: 'event_type', message: 'Choose the type of event.' }] : []),
        ...(!form.office_code ? [{ id: 'office_code', message: 'Choose the requesting office.' }] : []),
        ...(!form.venue.trim() ? [{ id: 'venue', message: 'Enter the venue.' }] : []),
        ...(!form.starts_at ? [{ id: 'starts_at', message: 'Choose when the event starts.' }] : []),
        ...(!form.ends_at ? [{ id: 'ends_at', message: 'Choose when the event ends.' }] : []),
        ...(form.starts_at && form.ends_at && form.ends_at <= form.starts_at
            ? [{ id: 'ends_at', message: 'The end must be after the start.' }]
            : []),
    ];
    form.clearErrors();
    if (missing.length) {
        missing.forEach((m) => form.setError(m.id as keyof typeof form.data, m.message));
        showFormProblems(missing);
        return;
    }
    form.post(route('personnel-requests.store'), { forceFormData: true, onError: (errors) => showServerErrors(errors) });
};
</script>

<template>
    <Head title="Request Personnel" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto w-full max-w-3xl p-4 lg:p-6">
            <h1 class="page-title">Request IT personnel</h1>
            <p class="mb-6 text-sm text-muted-foreground">
                Tell IT about your event. A dispatcher will review the request and assign personnel. Please submit at least a few days ahead.
            </p>

            <form class="grid gap-6" novalidate @submit.prevent="submit">
                <!-- Event -->
                <section class="surface-card grid gap-4 p-4 md:p-5">
                    <h2 class="card-title">Event</h2>
                    <div class="grid gap-2">
                        <Label for="title">Event title</Label>
                        <Input id="title" v-model="form.title" placeholder="e.g. Orientation Seminar on Data Privacy" maxlength="150" />
                        <InputError :message="form.errors.title" />
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="event_type">Type of event</Label>
                            <select id="event_type" v-model="form.event_type" :class="[fieldClass, 'h-10']">
                                <option v-for="t in options.event_types" :key="t.value" :value="t.value">{{ t.label }}</option>
                            </select>
                            <p v-if="!options.event_types.length" class="text-xs text-amber-700 dark:text-amber-400">
                                No event types yet. An admin sets them in Admin → Categories (Show in: Personnel request).
                            </p>
                            <InputError :message="form.errors.event_type" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="office_code">Requesting office</Label>
                            <select
                                id="office_code"
                                v-model="form.office_code"
                                :disabled="officeLocked"
                                :class="[fieldClass, 'h-10', officeLocked ? 'cursor-not-allowed bg-muted opacity-100' : '']"
                            >
                                <option value="" disabled>Choose office…</option>
                                <option v-for="o in offices" :key="o.code" :value="o.code">{{ o.name }}</option>
                            </select>
                            <p v-if="officeLocked" class="flex items-center gap-1 text-xs text-muted-foreground">
                                <Lock class="size-3" /> Requests are filed for your office.
                            </p>
                            <InputError :message="form.errors.office_code" />
                        </div>
                    </div>
                    <div class="grid gap-2">
                        <Label for="venue">Venue</Label>
                        <Input id="venue" v-model="form.venue" placeholder="e.g. Provincial Capitol Social Hall" maxlength="200" />
                        <InputError :message="form.errors.venue" />
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="starts_at">Starts</Label>
                            <Input id="starts_at" v-model="form.starts_at" type="datetime-local" :min="minDateTime" @change="onStartChange" />
                            <InputError :message="form.errors.starts_at" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="ends_at">Ends</Label>
                            <Input id="ends_at" v-model="form.ends_at" type="datetime-local" :min="form.starts_at || minDateTime" />
                            <InputError :message="form.errors.ends_at" />
                        </div>
                    </div>
                    <div class="grid gap-2">
                        <Label for="purpose">Purpose / other details <span class="text-muted-foreground">(optional)</span></Label>
                        <textarea
                            id="purpose"
                            v-model="form.purpose"
                            rows="3"
                            :class="[fieldClass, 'min-h-20']"
                            placeholder="Number of participants, program flow, anything IT should prepare…"
                        />
                        <InputError :message="form.errors.purpose" />
                    </div>
                </section>

                <!-- Personnel -->
                <section class="surface-card grid gap-4 p-4 md:p-5">
                    <h2 class="card-title">Personnel needed</h2>
                    <div class="grid max-w-xs gap-2">
                        <Label for="personnel_count">Number of IT personnel</Label>
                        <Input id="personnel_count" v-model.number="form.personnel_count" type="number" min="1" max="20" />
                        <InputError :message="form.errors.personnel_count" />
                    </div>
                    <div class="grid gap-2">
                        <Label>What will they do? <span class="text-muted-foreground">(choose any)</span></Label>
                        <div class="grid gap-2 sm:grid-cols-2">
                            <label
                                v-for="r in options.roles"
                                :key="r.value"
                                :class="[
                                    'flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-sm',
                                    form.roles_needed.includes(r.value) ? 'border-primary bg-primary/5' : '',
                                ]"
                            >
                                <input
                                    type="checkbox"
                                    class="size-4"
                                    :checked="form.roles_needed.includes(r.value)"
                                    @change="toggle(form.roles_needed, r.value)"
                                />
                                {{ r.label }}
                            </label>
                        </div>
                        <InputError :message="listError('roles_needed')" />
                    </div>
                </section>

                <!-- Equipment -->
                <section class="surface-card grid gap-4 p-4 md:p-5">
                    <h2 class="card-title">Equipment needed <span class="text-sm font-normal text-muted-foreground">(choose any)</span></h2>
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                        <label
                            v-for="e in options.equipment"
                            :key="e.value"
                            :class="[
                                'flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-sm',
                                form.equipment.includes(e.value) ? 'border-primary bg-primary/5' : '',
                            ]"
                        >
                            <input
                                type="checkbox"
                                class="size-4"
                                :checked="form.equipment.includes(e.value)"
                                @change="toggle(form.equipment, e.value)"
                            />
                            {{ e.label }}
                        </label>
                    </div>
                    <InputError :message="listError('equipment.')" />
                    <div class="grid gap-2">
                        <Label for="equipment_other">Other equipment <span class="text-muted-foreground">(optional)</span></Label>
                        <Input id="equipment_other" v-model="form.equipment_other" placeholder="e.g. 2 wireless mics, clicker" />
                        <InputError :message="form.errors.equipment_other" />
                    </div>
                </section>

                <!-- Contact + memo -->
                <section class="surface-card grid gap-4 p-4 md:p-5">
                    <h2 class="card-title">Contact person on the day</h2>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="contact_name">Name</Label>
                            <Input id="contact_name" v-model="form.contact_name" />
                            <InputError :message="form.errors.contact_name" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="contact_phone">Phone</Label>
                            <Input id="contact_phone" v-model="form.contact_phone" type="tel" />
                            <InputError :message="form.errors.contact_phone" />
                        </div>
                    </div>

                    <div class="grid gap-2">
                        <Label>Memo / letter request <span class="text-muted-foreground">(optional photo)</span></Label>
                        <input ref="memoInput" type="file" accept="image/*" class="hidden" @change="pickMemo" />
                        <div v-if="memoPreview" class="relative w-fit">
                            <img :src="memoPreview" alt="Memo preview" class="max-h-48 rounded-lg border" />
                            <button
                                type="button"
                                class="absolute right-1 top-1 rounded-full bg-black/60 p-1 text-white"
                                aria-label="Remove memo"
                                @click="clearMemo"
                            >
                                <X class="size-4" />
                            </button>
                        </div>
                        <Button v-else type="button" variant="outline" class="w-fit" @click="memoInput?.click()"
                            ><ImagePlus /> Attach memo photo</Button
                        >
                        <InputError :message="form.errors.memo" />
                    </div>
                </section>

                <div class="flex justify-end gap-2">
                    <Button variant="ghost" as-child><Link :href="route('personnel-requests.index')">Cancel</Link></Button>
                    <Button type="submit" :disabled="form.processing">
                        <LoaderCircle v-if="form.processing" class="animate-spin" />
                        Submit request
                    </Button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
