<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { CheckCircle2, X } from 'lucide-vue-next';
import { ref, watch } from 'vue';

const page = usePage<{ flash: { success: string | null } }>();
const message = ref<string | null>(null);
let timer: ReturnType<typeof setTimeout> | undefined;

watch(
    () => page.props.flash?.success,
    (value) => {
        message.value = value ?? null;
        clearTimeout(timer);
        if (value) timer = setTimeout(() => (message.value = null), 4000);
    },
    { immediate: true },
);
</script>

<template>
    <Transition
        enter-from-class="opacity-0 -translate-y-2"
        leave-to-class="opacity-0"
        enter-active-class="transition"
        leave-active-class="transition"
    >
        <div
            v-if="message"
            role="status"
            class="fixed right-4 top-4 z-50 flex max-w-sm items-center gap-2 rounded-lg border bg-background px-4 py-3 text-sm shadow-lg"
        >
            <CheckCircle2 class="size-4 shrink-0 text-emerald-600" />
            <span class="flex-1">{{ message }}</span>
            <button type="button" class="text-muted-foreground hover:text-foreground" aria-label="Dismiss" @click="message = null">
                <X class="size-4" />
            </button>
        </div>
    </Transition>
</template>
