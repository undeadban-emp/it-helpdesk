<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { fieldClass } from '@/lib/helpdesk';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Database, LoaderCircle } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{
    category: { id: number; description: string; remarks: string; show_in: 0 | 1 | 2 } | null;
    remarks: string[];
}>();

const editing = computed(() => props.category !== null);
const title = computed(() => (editing.value ? 'Edit category' : 'Add category'));
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Categories', href: '/admin/categories' },
    { title: props.category ? 'Edit' : 'Add', href: '#' },
];

const form = useForm({
    description: props.category?.description ?? '',
    remarks: props.category?.remarks ?? 'Discharged',
    show_in: (props.category?.show_in ?? 1) as 0 | 1 | 2,
});

const showInOptions: { value: 0 | 1 | 2; label: string; hint: string }[] = [
    { value: 1, label: 'New Ticket', hint: 'Offices pick it under "What kind of problem?" (is_online = 1).' },
    { value: 2, label: 'Personnel request', hint: 'Offices pick it under "Type of event" (is_online = 2).' },
    { value: 0, label: 'Not shown', hint: 'Kept in Accomplishment only (is_online = 0).' },
];

const submit = () => {
    if (props.category) {
        form.put(route('admin.categories.update', { category: props.category.id }));
    } else {
        form.post(route('admin.categories.store'));
    }
};
</script>

<template>
    <Head :title="title" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-2xl flex-col gap-6 p-4 lg:p-6">
            <PageHeader :title="title" description="Saved directly in the Accomplishment database and shared with that system." />

            <form class="surface-card grid gap-6 p-5 md:p-6" novalidate @submit.prevent="submit">
                <div class="grid gap-2">
                    <Label for="description">Category name</Label>
                    <Input
                        id="description"
                        v-model="form.description"
                        required
                        maxlength="95"
                        autofocus
                        placeholder="e.g. Hardware Repair and Maintenance"
                        :aria-invalid="!!form.errors.description"
                        aria-describedby="description-help description-error"
                    />
                    <p id="description-help" class="text-[12px] text-muted-foreground">This is what offices see under "What kind of problem?" or "Type of event".</p>
                    <InputError id="description-error" :message="form.errors.description" />
                </div>

                <div class="grid gap-2">
                    <Label for="remarks">Remarks</Label>
                    <select
                        id="remarks"
                        v-model="form.remarks"
                        :class="[fieldClass, 'h-10']"
                        :aria-invalid="!!form.errors.remarks"
                        aria-describedby="remarks-help remarks-error"
                    >
                        <option v-for="r in remarks" :key="r" :value="r">{{ r }}</option>
                    </select>
                    <p id="remarks-help" class="text-[12px] text-muted-foreground">
                        Used by the Accomplishment system (most categories use Discharged).
                    </p>
                    <InputError id="remarks-error" :message="form.errors.remarks" />
                </div>

                <fieldset class="grid gap-2" aria-describedby="show-in-error">
                    <legend class="mb-1 text-[11.5px] font-semibold uppercase tracking-wide text-muted-foreground">Where is it used?</legend>
                    <label
                        v-for="o in showInOptions"
                        :key="o.value"
                        :class="[
                            'flex cursor-pointer items-start gap-3 rounded-lg border p-3.5 hover:bg-muted/50',
                            form.show_in === o.value ? 'border-primary bg-primary/5' : '',
                        ]"
                    >
                        <input
                            v-model="form.show_in"
                            type="radio"
                            name="show_in"
                            :value="o.value"
                            class="mt-0.5 size-4 accent-[hsl(var(--primary))]"
                        />
                        <span>
                            <span class="block text-[13.5px] font-semibold">{{ o.label }}</span>
                            <span class="block text-[12.5px] text-muted-foreground">{{ o.hint }}</span>
                        </span>
                    </label>
                    <InputError id="show-in-error" :message="form.errors.show_in" />
                </fieldset>

                <div class="flex items-start gap-2 rounded-lg bg-muted/60 px-3 py-2.5 text-[12.5px] text-muted-foreground">
                    <Database class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                    Changes are recorded in the audit log and appear in the helpdesk right away.
                </div>

                <div class="flex flex-col-reverse gap-2 border-t pt-5 sm:flex-row sm:justify-end">
                    <Button variant="outline" as-child>
                        <Link :href="route('admin.categories.index')">Cancel</Link>
                    </Button>
                    <Button type="submit" :disabled="form.processing">
                        <LoaderCircle v-if="form.processing" class="animate-spin" />
                        {{ editing ? 'Save changes' : 'Add category' }}
                    </Button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
