<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { getInitials } from '@/composables/useInitials';
import AppLayout from '@/layouts/AppLayout.vue';
import { fieldClass, type LabelValue, type Option, type Paginated } from '@/lib/helpdesk';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Pencil, Search, Trash2, UserPlus } from 'lucide-vue-next';
import { reactive, watch } from 'vue';

interface Row {
    id: number;
    name: string;
    username: string;
    email: string | null;
    phone: string | null;
    role: LabelValue;
    office: string | null;
    open_tickets: number;
    accomplishment_linked: boolean;
}

const props = defineProps<{
    users: Paginated<Row>;
    roles: Option[];
    filters: { q: string; role: string };
}>();

const page = usePage<SharedData>();
const breadcrumbs: BreadcrumbItem[] = [{ title: 'Users', href: '/admin/users' }];

const filters = reactive({ ...props.filters });
let timer: ReturnType<typeof setTimeout> | undefined;
const apply = () => router.get(route('admin.users.index'), { ...filters }, { preserveState: true, replace: true });
watch(() => filters.role, apply);
watch(
    () => filters.q,
    () => {
        clearTimeout(timer);
        timer = setTimeout(apply, 350);
    },
);

const roleTone: Record<string, string> = {
    admin: 'badge-violet',
    dispatcher: 'badge-info',
    technician: 'badge-primary',
    requester: 'badge-neutral',
};

const remove = (u: Row) => {
    if (!confirm(`Delete the account of ${u.name} (@${u.username})? This cannot be undone.`)) return;
    router.delete(route('admin.users.destroy', { user: u.id }), { preserveScroll: true });
};
</script>

<template>
    <Head title="Users" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-6 p-4 lg:p-6">
            <PageHeader title="Users" description="Create accounts for office staff and IT personnel, reset passwords, and set roles.">
                <template #actions>
                    <Button as-child>
                        <Link :href="route('admin.users.create')"><UserPlus /> New user</Link>
                    </Button>
                </template>
            </PageHeader>

            <p
                v-if="page.props.errors?.delete"
                class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-[13px] text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300"
            >
                {{ page.props.errors.delete }}
            </p>

            <div class="surface-card overflow-hidden">
                <div class="flex flex-col gap-3 p-3.5 lg:flex-row lg:items-center">
                    <h2 class="card-title shrink-0">User list</h2>
                    <div class="flex flex-1 flex-col gap-2 sm:flex-row lg:justify-end">
                        <div class="relative sm:w-72">
                            <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input v-model="filters.q" placeholder="Search name, username or email…" class="pl-9" />
                        </div>
                        <select v-model="filters.role" :class="[fieldClass, 'h-10 sm:w-44']" aria-label="Filter by role">
                            <option value="">All roles</option>
                            <option v-for="r in roles" :key="r.value" :value="r.value">{{ r.label }}</option>
                        </select>
                    </div>
                </div>

                <div class="overflow-x-auto border-t">
                    <table class="data-table min-w-[760px]">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Role</th>
                                <th>Office</th>
                                <th>Contact</th>
                                <th class="!text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="u in users.data" :key="u.id">
                                <td>
                                    <div class="flex items-center gap-2.5">
                                        <span
                                            class="grid size-8 shrink-0 place-items-center rounded-full bg-muted text-[11px] font-bold text-foreground"
                                            >{{ getInitials(u.name) }}</span
                                        >
                                        <div class="min-w-0">
                                            <div class="truncate font-semibold">
                                                {{ u.name }}
                                                <span v-if="u.id === page.props.auth.user.id" class="text-[11px] font-normal text-muted-foreground"
                                                    >(you)</span
                                                >
                                            </div>
                                            <div class="font-mono text-[11px] text-muted-foreground">@{{ u.username }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span :class="['badge-soft', roleTone[u.role.value]]">{{ u.role.label }}</span>
                                    <div v-if="u.role.value !== 'requester'" class="mt-1 text-[11px] text-muted-foreground">
                                        {{ u.open_tickets }} open ·
                                        <span :class="u.accomplishment_linked ? 'text-primary' : 'text-amber-700 dark:text-amber-400'">
                                            {{ u.accomplishment_linked ? 'Accomplishment linked' : 'Not linked to Accomplishment' }}
                                        </span>
                                    </div>
                                </td>
                                <td class="max-w-56 truncate text-muted-foreground" :title="u.office ?? ''">{{ u.office ?? '—' }}</td>
                                <td class="text-[12px] text-muted-foreground">
                                    <div>{{ u.email ?? '—' }}</div>
                                    <div v-if="u.phone">{{ u.phone }}</div>
                                </td>
                                <td>
                                    <div class="flex justify-end gap-1">
                                        <Button variant="ghost" size="sm" as-child>
                                            <Link :href="route('admin.users.edit', { user: u.id })"><Pencil /> Edit</Link>
                                        </Button>
                                        <Button
                                            v-if="u.id !== page.props.auth.user.id"
                                            variant="ghost"
                                            size="sm"
                                            class="text-red-600 hover:bg-red-50 hover:text-red-700 dark:hover:bg-red-950/40"
                                            :aria-label="`Delete ${u.name}`"
                                            @click="remove(u)"
                                        >
                                            <Trash2 />
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-if="!users.data.length" class="border-t px-4 py-12 text-center text-[13px] text-muted-foreground">No users found.</div>

                <div v-if="users.total" class="border-t p-3.5">
                    <Pagination :links="users.links" :from="users.from" :to="users.to" :total="users.total" />
                </div>
            </div>
        </div>
    </AppLayout>
</template>
