<script setup lang="ts">
import SearchSelect from '@/components/SearchSelect.vue';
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
import { computed, onBeforeUnmount, ref, watch } from 'vue';

interface Category {
    id: number;
    name: string;
    description: string | null;
    default_priority: string;
}

const props = defineProps<{
    offices: Office[];
    categories: Category[];
    priorities: Option[];
    defaults: { office_code: string | null; contact_phone: string | null };
    officeLocked: boolean;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Tickets', href: '/tickets' },
    { title: 'New Ticket', href: '/tickets/create' },
];

const form = useForm({
    office_code: props.defaults.office_code ?? '',
    category_id: '' as number | '',
    subject: '',
    description: '',
    priority: 'normal',
    asset_tag: '',
    contact_phone: props.defaults.contact_phone ?? '',
    attachments: [] as File[],
});

const selectedCategory = computed(() => props.categories.find((c) => c.id === form.category_id));

// Suggest the category's usual priority until the user picks one themselves.
const priorityTouched = ref(false);
watch(selectedCategory, (c) => {
    if (c && !priorityTouched.value) form.priority = c.default_priority;
});

const previews = ref<string[]>([]);
const fileInput = ref<HTMLInputElement>();

const addFiles = (e: Event) => {
    const files = Array.from((e.target as HTMLInputElement).files ?? []);
    for (const f of files.slice(0, 5 - form.attachments.length)) {
        form.attachments.push(f);
        previews.value.push(URL.createObjectURL(f));
    }
    if (fileInput.value) fileInput.value.value = '';
};

const removeFile = (i: number) => {
    URL.revokeObjectURL(previews.value[i]);
    form.attachments.splice(i, 1);
    previews.value.splice(i, 1);
};

onBeforeUnmount(() => previews.value.forEach((u) => URL.revokeObjectURL(u)));

const attachmentError = computed(() => Object.entries(form.errors).find(([k]) => k.startsWith('attachments'))?.[1]);

/** Check the required fields first; a SweetAlert lists what is missing and the fields turn red. */
const submit = () => {
    const missing: FormProblem[] = [
        ...(!form.office_code ? [{ id: 'office_code', message: 'Choose your office.' }] : []),
        ...(!form.category_id ? [{ id: 'category_id', message: 'Choose what kind of problem it is.' }] : []),
        ...(!form.subject.trim() ? [{ id: 'subject', message: 'Enter a short subject.' }] : []),
        ...(!form.description.trim() ? [{ id: 'description', message: 'Describe the problem.' }] : []),
    ];
    form.clearErrors();
    if (missing.length) {
        missing.forEach((m) => form.setError(m.id as keyof typeof form.data, m.message));
        showFormProblems(missing);
        return;
    }
    form.post(route('tickets.store'), { forceFormData: true, onError: (errors) => showServerErrors(errors) });
};
</script>

<template>
    <Head title="New Ticket" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto w-full max-w-3xl p-4 lg:p-6">
            <h1 class="page-title">Request IT support</h1>
            <p class="page-subtitle">Describe the problem. IT will be notified right away and you can follow the progress here.</p>

            <form class="surface-card mt-6 grid gap-6 p-4 md:p-6" novalidate @submit.prevent="submit">
                <div class="grid gap-6 md:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="office_code">Office</Label>
                        <select
                            id="office_code"
                            v-model="form.office_code"
                            required
                            :disabled="officeLocked"
                            :class="[fieldClass, 'h-10', officeLocked ? 'cursor-not-allowed bg-muted opacity-100' : '']"
                        >
                            <option value="" disabled>Select office…</option>
                            <option v-for="o in offices" :key="o.code" :value="o.code">{{ o.name }}</option>
                        </select>
                        <p v-if="officeLocked" class="flex items-center gap-1 text-xs text-muted-foreground">
                            <Lock class="size-3" /> Tickets are filed for your office.
                        </p>
                        <InputError :message="form.errors.office_code" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="category_id">What kind of problem?</Label>
                        <SearchSelect
                            id="category_id"
                            v-model="form.category_id"
                            :options="categories.map((c) => ({ value: c.id, label: c.name, hint: c.description }))"
                            placeholder="Select category…"
                            search-placeholder="Search problems, e.g. printer, internet…"
                            empty-text="No matching problem. Try another word."
                            :invalid="!!form.errors.category_id"
                        />
                        <p v-if="selectedCategory?.description" class="text-xs text-muted-foreground">{{ selectedCategory.description }}</p>
                        <InputError :message="form.errors.category_id" />
                    </div>
                </div>

                <div class="grid gap-2">
                    <Label for="subject">Subject</Label>
                    <Input id="subject" v-model="form.subject" required maxlength="150" placeholder="e.g. Computer won't turn on" />
                    <InputError :message="form.errors.subject" />
                </div>

                <div class="grid gap-2">
                    <Label for="description">Details</Label>
                    <textarea
                        id="description"
                        v-model="form.description"
                        required
                        rows="5"
                        maxlength="5000"
                        :class="fieldClass"
                        placeholder="What happened? Any error message? When did it start? Who is affected?"
                    />
                    <InputError :message="form.errors.description" />
                </div>

                <fieldset class="grid gap-2">
                    <legend class="mb-2 text-[11.5px] font-semibold tracking-wide text-muted-foreground uppercase">How urgent is it?</legend>
                    <div class="grid grid-cols-2 gap-2 md:grid-cols-4">
                        <label
                            v-for="p in priorities"
                            :key="p.value"
                            :class="[
                                'cursor-pointer rounded-lg border p-3 text-sm transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring',
                                form.priority === p.value ? 'border-primary bg-primary/5' : 'hover:bg-accent/50',
                            ]"
                        >
                            <input
                                v-model="form.priority"
                                type="radio"
                                name="priority"
                                :value="p.value"
                                class="sr-only"
                                @change="priorityTouched = true"
                            />
                            <span class="block font-medium">{{ p.label }}</span>
                            <span class="block text-xs text-muted-foreground">{{ p.hint }}</span>
                        </label>
                    </div>
                    <InputError :message="form.errors.priority" />
                </fieldset>

                <div class="grid gap-6 md:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="asset_tag">PC / asset number <span class="text-muted-foreground">(optional)</span></Label>
                        <Input id="asset_tag" v-model="form.asset_tag" maxlength="50" placeholder="Sticker on the unit, e.g. PGSDS-PC-0123" />
                        <InputError :message="form.errors.asset_tag" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="contact_phone">Contact number <span class="text-muted-foreground">(optional)</span></Label>
                        <Input id="contact_phone" v-model="form.contact_phone" type="tel" maxlength="20" placeholder="Local or mobile" />
                        <InputError :message="form.errors.contact_phone" />
                    </div>
                </div>

                <div class="grid gap-2">
                    <span class="text-[11.5px] font-semibold tracking-wide text-muted-foreground uppercase">Photos <span class="font-normal tracking-normal normal-case">(optional, up to 5)</span></span>
                    <div class="flex flex-wrap gap-3">
                        <div v-for="(src, i) in previews" :key="src" class="relative size-24 overflow-hidden rounded-lg border">
                            <img :src="src" alt="" class="size-full object-cover" />
                            <button
                                type="button"
                                class="absolute right-1 top-1 rounded-full bg-black/60 p-0.5 text-white"
                                :aria-label="`Remove photo ${i + 1}`"
                                @click="removeFile(i)"
                            >
                                <X class="size-3.5" />
                            </button>
                        </div>
                        <label
                            v-if="form.attachments.length < 5"
                            class="flex size-24 cursor-pointer flex-col items-center justify-center gap-1 rounded-lg border border-dashed text-xs text-muted-foreground hover:bg-accent/50"
                        >
                            <ImagePlus class="size-5" />
                            Add photo
                            <input ref="fileInput" type="file" accept="image/*" multiple class="sr-only" @change="addFiles" />
                        </label>
                    </div>
                    <InputError :message="attachmentError" />
                </div>

                <div class="flex justify-end gap-2 border-t pt-4">
                    <Button variant="outline" as-child>
                        <Link :href="route('tickets.index')">Cancel</Link>
                    </Button>
                    <Button type="submit" :disabled="form.processing">
                        <LoaderCircle v-if="form.processing" class="animate-spin" />
                        Submit ticket
                    </Button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
