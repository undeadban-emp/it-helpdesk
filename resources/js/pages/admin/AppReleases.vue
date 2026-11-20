<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import Pagination from '@/components/Pagination.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { fieldClass, formatDate, type Paginated } from '@/lib/helpdesk';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Copy, Download, FileUp, Smartphone, Trash2, X } from 'lucide-vue-next';
import { ref } from 'vue';

interface Release {
    id: number;
    version_name: string;
    version_code: number;
    original_name: string;
    size: number;
    sha256: string;
    release_notes: string | null;
    is_mandatory: boolean;
    is_latest: boolean;
    uploaded_by: string | null;
    created_at: string | null;
}

const props = defineProps<{ releases: Paginated<Release>; next_version_code: number; api_url: string }>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Android App', href: '/admin/app-releases' }];

const form = useForm({
    apk: null as File | null,
    version_name: '',
    version_code: props.next_version_code as number | '',
    release_notes: '',
    is_mandatory: false,
});

const fileInput = ref<HTMLInputElement>();

const pickFile = (e: Event) => {
    form.apk = (e.target as HTMLInputElement).files?.[0] ?? null;
    form.clearErrors('apk');
};

const clearFile = () => {
    form.apk = null;
    if (fileInput.value) fileInput.value.value = '';
};

const submit = () =>
    form.post(route('admin.app-releases.store'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            form.version_code = props.next_version_code;
            clearFile();
        },
    });

const remove = (r: Release) => {
    if (!confirm(`Delete version ${r.version_name} (${r.version_code})? The APK file will be removed.`)) return;
    router.delete(route('admin.app-releases.destroy', { app_release: r.id }), { preserveScroll: true });
};

const formatSize = (bytes: number) => {
    if (bytes >= 1024 * 1024) return `${(bytes / 1024 / 1024).toFixed(1)} MB`;
    if (bytes >= 1024) return `${(bytes / 1024).toFixed(0)} KB`;
    return `${bytes} B`;
};

const copied = ref(false);
const copyApiUrl = async () => {
    try {
        await navigator.clipboard.writeText(props.api_url);
        copied.value = true;
        setTimeout(() => (copied.value = false), 1500);
    } catch {
        /* clipboard unavailable (http) */
    }
};
</script>

<template>
    <Head title="Android App" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-6 p-4 lg:p-6">
            <div>
                <h1 class="page-title flex items-center gap-2"><Smartphone class="size-5 text-primary" /> Android App</h1>
                <p class="page-subtitle">
                    Upload new APK builds. The app checks its installed version code against the latest one here and offers the update.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2 rounded-xl border bg-muted/30 px-4 py-3 text-sm">
                <span class="text-muted-foreground">Version-check API:</span>
                <code class="break-all font-mono text-xs">GET {{ api_url }}?version_code=&lt;installed code&gt;</code>
                <Button variant="ghost" size="sm" @click="copyApiUrl"><Copy /> {{ copied ? 'Copied' : 'Copy' }}</Button>
            </div>

            <form class="surface-card grid gap-4 p-4" @submit.prevent="submit">
                <h2 class="card-title">Upload a new version</h2>

                <div class="grid gap-2">
                    <Label for="apk">APK file</Label>
                    <input
                        id="apk"
                        ref="fileInput"
                        type="file"
                        accept=".apk,application/vnd.android.package-archive"
                        class="hidden"
                        @change="pickFile"
                    />
                    <div class="flex flex-wrap items-center gap-2">
                        <Button type="button" variant="outline" @click="fileInput?.click()"><FileUp /> Choose .apk</Button>
                        <span v-if="form.apk" class="flex items-center gap-1 text-sm">
                            {{ form.apk.name }} <span class="text-muted-foreground">({{ formatSize(form.apk.size) }})</span>
                            <button type="button" class="text-muted-foreground hover:text-foreground" aria-label="Remove file" @click="clearFile">
                                <X class="size-4" />
                            </button>
                        </span>
                        <span v-else class="text-sm text-muted-foreground">No file chosen (max 200 MB)</span>
                    </div>
                    <InputError :message="form.errors.apk" />
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="version_name">Version name</Label>
                        <Input id="version_name" v-model="form.version_name" placeholder="e.g. 1.2.0" />
                        <p class="text-xs text-muted-foreground">Shown to users (Android <code>versionName</code>).</p>
                        <InputError :message="form.errors.version_name" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="version_code">Version code</Label>
                        <Input id="version_code" v-model="form.version_code" type="number" min="1" />
                        <p class="text-xs text-muted-foreground">
                            Must match <code>versionCode</code> in your build.gradle and be higher than the last upload.
                        </p>
                        <InputError :message="form.errors.version_code" />
                    </div>
                </div>

                <div class="grid gap-2">
                    <Label for="release_notes">Release notes <span class="text-muted-foreground">(optional)</span></Label>
                    <textarea
                        id="release_notes"
                        v-model="form.release_notes"
                        rows="3"
                        :class="[fieldClass, 'min-h-20 py-2']"
                        placeholder="What's new in this version?"
                    />
                    <InputError :message="form.errors.release_notes" />
                </div>

                <label class="flex items-start gap-2 text-sm">
                    <input v-model="form.is_mandatory" type="checkbox" class="mt-0.5 size-4" />
                    <span>
                        <span class="font-medium">Mandatory update</span>
                        <span class="block text-muted-foreground">Users on older versions must update before using the app.</span>
                    </span>
                </label>

                <div v-if="form.progress" class="h-2 overflow-hidden rounded-full bg-muted">
                    <div class="h-full bg-primary transition-all" :style="{ width: `${form.progress.percentage ?? 0}%` }" />
                </div>

                <div class="flex justify-end">
                    <Button type="submit" :disabled="form.processing || !form.apk">
                        {{ form.processing ? `Uploading… ${form.progress?.percentage ?? 0}%` : 'Upload version' }}
                    </Button>
                </div>
            </form>

            <div class="surface-card overflow-x-auto">
                <table class="data-table min-w-[760px]">
                    <thead>
                        <tr>
                            <th>Version</th>
                            <th>Code</th>
                            <th>Size</th>
                            <th>Notes</th>
                            <th>Uploaded</th>
                            <th class="!text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="!releases.data.length">
                            <td colspan="6" class="px-4 py-8 text-center text-muted-foreground">No versions uploaded yet.</td>
                        </tr>
                        <tr v-for="r in releases.data" :key="r.id">
                            <td>
                                <div class="flex flex-wrap items-center gap-1.5 font-medium">
                                    {{ r.version_name }}
                                    <span
                                        v-if="r.is_latest"
                                        class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300"
                                    >
                                        Latest
                                    </span>
                                    <span
                                        v-if="r.is_mandatory"
                                        class="rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-800 dark:bg-amber-950 dark:text-amber-300"
                                    >
                                        Mandatory
                                    </span>
                                </div>
                                <div class="max-w-48 truncate text-xs text-muted-foreground" :title="r.original_name">{{ r.original_name }}</div>
                            </td>
                            <td class="font-mono">{{ r.version_code }}</td>
                            <td class="whitespace-nowrap">{{ formatSize(r.size) }}</td>
                            <td class="max-w-64 whitespace-pre-line text-xs text-muted-foreground">{{ r.release_notes || '—' }}</td>
                            <td class="text-xs">
                                <div>{{ formatDate(r.created_at) }}</div>
                                <div class="text-muted-foreground">{{ r.uploaded_by ?? '—' }}</div>
                            </td>
                            <td>
                                <div class="flex justify-end gap-1">
                                    <Button variant="ghost" size="sm" as-child>
                                        <a :href="route('admin.app-releases.download', { appRelease: r.id })"><Download /> APK</a>
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        class="text-red-600 hover:text-red-700"
                                        :aria-label="`Delete version ${r.version_name}`"
                                        @click="remove(r)"
                                    >
                                        <Trash2 />
                                    </Button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Pagination :links="releases.links" :from="releases.from" :to="releases.to" :total="releases.total" />
        </div>
    </AppLayout>
</template>
