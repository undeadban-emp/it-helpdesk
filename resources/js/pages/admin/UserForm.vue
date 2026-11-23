<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { fieldClass, type Office, type Option } from '@/lib/helpdesk';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { KeyRound, LoaderCircle } from 'lucide-vue-next';
import { computed } from 'vue';

interface EditableUser {
    id: number;
    name: string;
    username: string;
    email: string | null;
    phone: string | null;
    role: string;
    office_code: string | null;
    max_active_tickets: number;
    skills: number[];
    accomplishment_user_id: number | null;
    is_self: boolean;
}

const props = defineProps<{
    user: EditableUser | null;
    roles: Option[];
    offices: Office[];
    categories: { id: number; name: string }[];
    accomplishmentUsers: { value: number; label: string; username: string }[];
    accomplishmentSuggested: number | null;
    accomplishmentOffline: boolean;
}>();

const editing = computed(() => props.user !== null);
const title = computed(() => (props.user ? `Edit ${props.user.name}` : 'New user'));
const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: 'Users', href: '/admin/users' },
    { title: title.value, href: props.user ? `/admin/users/${props.user.id}/edit` : '/admin/users/create' },
]);

const form = useForm({
    name: props.user?.name ?? '',
    username: props.user?.username ?? '',
    email: props.user?.email ?? '',
    phone: props.user?.phone ?? '',
    role: props.user?.role ?? 'requester',
    office_code: props.user?.office_code ?? '',
    max_active_tickets: props.user?.max_active_tickets ?? 3,
    skills: [...(props.user?.skills ?? [])] as number[],
    accomplishment_user_id: (props.user?.accomplishment_user_id ?? props.accomplishmentSuggested ?? '') as number | '',
    password: '',
    password_confirmation: '',
});

const isStaff = computed(() => form.role !== 'requester');

const roleHelp: Record<string, string> = {
    requester: 'Office staff — files tickets and follows their progress.',
    technician: 'IT personnel — accepts tickets and resolves them.',
    dispatcher: 'Manages the queue — assigns technicians and sees the Live Map.',
    admin: 'Full access, including users and office locations.',
};

const submit = () => {
    const options = { preserveScroll: true, onFinish: () => form.reset('password', 'password_confirmation') };
    if (props.user) form.put(route('admin.users.update', { user: props.user.id }), options);
    else form.post(route('admin.users.store'), options);
};
</script>

<template>
    <Head :title="title" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto w-full max-w-3xl p-4 lg:p-6">
            <h1 class="page-title">{{ title }}</h1>
            <p v-if="user" class="mt-1 font-mono text-sm text-muted-foreground">@{{ user.username }}</p>

            <form class="mt-6 grid gap-6" @submit.prevent="submit">
                <section class="surface-card grid gap-6 p-4 md:p-6">
                    <h2 class="card-title">Account</h2>
                    <div class="grid gap-6 md:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="name">Full name</Label>
                            <Input id="name" v-model="form.name" required autocomplete="off" />
                            <InputError :message="form.errors.name" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="username">Username</Label>
                            <Input
                                id="username"
                                v-model="form.username"
                                required
                                minlength="3"
                                maxlength="30"
                                autocapitalize="none"
                                spellcheck="false"
                                autocomplete="off"
                                @input="form.username = form.username.toLowerCase().replace(/\s/g, '')"
                            />
                            <InputError :message="form.errors.username" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="email">Email <span class="text-muted-foreground">(optional)</span></Label>
                            <Input id="email" v-model="form.email" type="email" autocomplete="off" />
                            <InputError :message="form.errors.email" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="phone">Mobile / local no. <span class="text-muted-foreground">(optional)</span></Label>
                            <Input id="phone" v-model="form.phone" type="tel" autocomplete="off" />
                            <InputError :message="form.errors.phone" />
                        </div>
                    </div>
                </section>

                <section class="surface-card grid gap-6 p-4 md:p-6">
                    <h2 class="card-title">Role & office</h2>
                    <div class="grid gap-6 md:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="role">Role</Label>
                            <select id="role" v-model="form.role" required :disabled="user?.is_self" :class="[fieldClass, 'h-10']">
                                <option v-for="r in roles" :key="r.value" :value="r.value">{{ r.label }}</option>
                            </select>
                            <p class="text-xs text-muted-foreground">
                                {{ user?.is_self ? 'You cannot change your own role.' : roleHelp[form.role] }}
                            </p>
                            <InputError :message="form.errors.role" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="office_code">
                                Office <span v-if="isStaff" class="text-muted-foreground">(optional for IT staff)</span>
                            </Label>
                            <select id="office_code" v-model="form.office_code" :required="!isStaff" :class="[fieldClass, 'h-10']">
                                <option value="">— none —</option>
                                <option v-for="o in offices" :key="o.code" :value="o.code">{{ o.name }}</option>
                            </select>
                            <InputError :message="form.errors.office_code" />
                        </div>
                    </div>

                    <template v-if="isStaff">
                        <div class="grid gap-2 md:max-w-56">
                            <Label for="max">Max active tickets</Label>
                            <Input id="max" v-model.number="form.max_active_tickets" type="number" min="1" max="20" />
                            <p class="text-xs text-muted-foreground">How many tickets they can hold at once.</p>
                            <InputError :message="form.errors.max_active_tickets" />
                        </div>
                        <div class="grid gap-2 md:max-w-lg">
                            <Label for="accomplishment_user_id">Accomplishment account</Label>
                            <select
                                id="accomplishment_user_id"
                                v-model="form.accomplishment_user_id"
                                :disabled="accomplishmentOffline"
                                :class="[fieldClass, 'h-10']"
                                aria-describedby="accomplishment-help"
                            >
                                <option value="">— not linked —</option>
                                <option v-for="a in accomplishmentUsers" :key="a.value" :value="a.value">{{ a.label }} (@{{ a.username }})</option>
                            </select>
                            <p id="accomplishment-help" class="text-xs text-muted-foreground">
                                <template v-if="accomplishmentOffline">The Accomplishment database (ITU-SERVER) can't be reached right now.</template>
                                <template v-else-if="!user?.accomplishment_user_id && accomplishmentSuggested">
                                    Suggested match pre-selected. Resolved tickets are recorded in Accomplishment for this account.
                                </template>
                                <template v-else>Resolved tickets are recorded in Accomplishment for this account.</template>
                            </p>
                            <InputError :message="form.errors.accomplishment_user_id" />
                        </div>
                        <fieldset class="grid gap-2">
                            <legend class="text-[11.5px] font-semibold uppercase tracking-wide text-muted-foreground">
                                Skills <span class="font-normal text-muted-foreground">(categories shown in their job pool)</span>
                            </legend>
                            <div class="grid gap-2 sm:grid-cols-2">
                                <label v-for="c in categories" :key="c.id" class="flex items-center gap-2 text-sm">
                                    <input v-model="form.skills" type="checkbox" :value="c.id" class="size-4 rounded border-input accent-primary" />
                                    {{ c.name }}
                                </label>
                            </div>
                            <p class="text-xs text-muted-foreground">Leave all unchecked to show every category.</p>
                        </fieldset>
                    </template>
                </section>

                <section class="surface-card grid gap-6 p-4 md:p-6">
                    <h2 class="flex items-center gap-2 font-medium"><KeyRound class="size-4" /> {{ editing ? 'Reset password' : 'Password' }}</h2>
                    <p v-if="editing" class="-mt-3 text-sm text-muted-foreground">Leave blank to keep the current password.</p>
                    <div class="grid gap-6 md:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="password">{{ editing ? 'New password' : 'Password' }}</Label>
                            <Input id="password" v-model="form.password" type="password" :required="!editing" autocomplete="new-password" />
                            <InputError :message="form.errors.password" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="password_confirmation">Confirm password</Label>
                            <Input
                                id="password_confirmation"
                                v-model="form.password_confirmation"
                                type="password"
                                :required="!editing || !!form.password"
                                autocomplete="new-password"
                            />
                        </div>
                    </div>
                </section>

                <div class="flex justify-end gap-2">
                    <Button variant="outline" as-child>
                        <Link :href="route('admin.users.index')">Cancel</Link>
                    </Button>
                    <Button type="submit" :disabled="form.processing">
                        <LoaderCircle v-if="form.processing" class="animate-spin" />
                        {{ editing ? 'Save changes' : 'Create user' }}
                    </Button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
